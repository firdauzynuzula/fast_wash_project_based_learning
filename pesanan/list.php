<?php
$title = 'Daftar Pesanan';
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';

// Otorisasi peran: hanya pemilik dan karyawan (serta alias sesi lama 'admin')
$role = $_SESSION['role'] ?? '';
if (!in_array($role, ['pemilik', 'karyawan', 'admin'], true)) {
    header('Location: ' . $base . '');
    exit;
}

$listPath     = 'pesanan';
$detailPath   = 'pesanan/detail';
$newOrderPath = 'pesanan/tambah';

$breadcrumb = [
    ['label' => 'Pesanan', 'url' => $listPath],
    ['label' => 'Daftar Pesanan', 'url' => ''],
];

// Filter & pencarian
$cari            = trim($_GET['cari'] ?? '');
$statusRaw       = trim($_GET['status'] ?? '');
$bayarRaw        = trim($_GET['bayar'] ?? '');
$allowedStatus   = ['diterima', 'diproses', 'selesai', 'diambil'];
$allowedBayar    = ['belum_lunas', 'sebagian', 'lunas'];
$filterStatus    = in_array($statusRaw, $allowedStatus, true) ? $statusRaw : '';
$filterBayar     = in_array($bayarRaw, $allowedBayar, true) ? $bayarRaw : '';

// Pagination (whitelist jumlah baris per halaman, default 5)
$allowedPerPage  = [5, 10, 25, 50];
$perPageRaw      = (int) ($_GET['per_page'] ?? 5);
$limit           = in_array($perPageRaw, $allowedPerPage, true) ? $perPageRaw : 5;
$halamanAktif    = max(1, (int) ($_GET['page'] ?? 1));

$sqlWhere = " WHERE 1=1";
$params = [];

if ($cari !== '') {
    $sqlWhere .= " AND (g.kode_pesanan ILIKE :cari OR g.semua_kode ILIKE :cari OR g.nama_pelanggan ILIKE :cari OR g.no_telepon ILIKE :cari)";
    $params['cari'] = '%' . $cari . '%';
}
if ($filterStatus !== '') {
    $sqlWhere .= " AND g.progres_cucian = :status";
    $params['status'] = $filterStatus;
}
if ($filterBayar !== '') {
    $sqlWhere .= " AND g.status_pembayaran = :bayar";
    $params['bayar'] = $filterBayar;
}

$cteGrup = "
    WITH bayar_per_pesanan AS (
        SELECT id_pesanan, COALESCE(SUM(jumlah_bayar), 0) AS terbayar
          FROM riwayat_transaksi
         WHERE status_transaksi = 'lunas'
         GROUP BY id_pesanan
    ),
    grup_pesanan AS (
        SELECT COALESCE(NULLIF(p.token_nota, ''), p.id_pesanan::TEXT) AS group_key,
               MIN(p.id_pesanan) AS id_pesanan,
               REGEXP_REPLACE(MIN(p.kode_pesanan), '-[0-9]+$', '') AS kode_pesanan,
               MIN(pl.nama) AS nama_pelanggan,
               MIN(pl.no_telepon) AS no_telepon,
               MAX(p.tanggal_pesan) AS tanggal_pesan,
               COUNT(*) AS jumlah_item,
               CASE
                   WHEN BOOL_AND(p.status = 'diambil') THEN 'diambil'
                   WHEN BOOL_AND(p.status IN ('selesai', 'diambil')) THEN 'selesai'
                   WHEN BOOL_OR(p.status IN ('diproses', 'selesai', 'diambil')) THEN 'diproses'
                   ELSE 'diterima'
               END AS progres_cucian,
               CASE
                   WHEN BOOL_AND(p.status_bayar = 'lunas') THEN 'lunas'
                   WHEN BOOL_OR(p.status_bayar IN ('lunas', 'sebagian')) THEN 'sebagian'
                   ELSE 'belum_lunas'
               END AS status_pembayaran,
               SUM(p.total_harga) AS total_harga,
               SUM(GREATEST(0, p.total_harga - COALESCE(bp.terbayar, 0))) AS sisa_tagihan,
               STRING_AGG(p.kode_pesanan, ' ') AS semua_kode
          FROM pesanan p
          JOIN pelanggan pl ON pl.id_pelanggan = p.id_pelanggan
          LEFT JOIN bayar_per_pesanan bp ON bp.id_pesanan = p.id_pesanan
         GROUP BY COALESCE(NULLIF(p.token_nota, ''), p.id_pesanan::TEXT)
    )
";

$stmtCount = $pdo->prepare($cteGrup . "SELECT COUNT(*) FROM grup_pesanan g" . $sqlWhere);
$stmtCount->execute($params);
$totalPesanan = (int) $stmtCount->fetchColumn();
$totalHalaman = max(1, (int) ceil($totalPesanan / $limit));
$halamanAktif = min($halamanAktif, $totalHalaman);
$offset       = ($halamanAktif - 1) * $limit;

$sql = $cteGrup . "
    SELECT g.group_key,
           g.id_pesanan,
           g.kode_pesanan,
           g.nama_pelanggan,
           g.jumlah_item,
           g.progres_cucian,
           g.status_pembayaran,
           g.total_harga,
           g.sisa_tagihan
      FROM grup_pesanan g
      {$sqlWhere}
     ORDER BY g.tanggal_pesan DESC, g.id_pesanan DESC
     LIMIT :limit OFFSET :offset
";
$stmt = $pdo->prepare($sql);
foreach ($params as $key => $val) {
    $stmt->bindValue(':' . $key, $val, PDO::PARAM_STR);
}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$daftarPesanan = $stmt->fetchAll();

// Ambil rincian sub-pesanan yang belum lunas untuk baris yang tampil (keperluan modal Bayar)
$unpaidByGroup = [];
if (!empty($daftarPesanan)) {
    $groupKeys = array_values(array_unique(array_column($daftarPesanan, 'group_key')));
    $phKeys    = implode(',', array_fill(0, count($groupKeys), '?'));
    $stmtSub   = $pdo->prepare("
        SELECT COALESCE(NULLIF(p.token_nota, ''), p.id_pesanan::TEXT) AS group_key,
               p.id_pesanan,
               p.kode_pesanan,
               p.total_harga,
               GREATEST(0, p.total_harga - COALESCE((
                   SELECT SUM(rt.jumlah_bayar)
                     FROM riwayat_transaksi rt
                    WHERE rt.id_pesanan = p.id_pesanan AND rt.status_transaksi = 'lunas'
               ), 0)) AS sisa_tagihan,
               (SELECT string_agg(l.nama_layanan, ', ')
                  FROM detail_pesanan d
                  JOIN layanan l ON l.id_layanan = d.id_layanan
                 WHERE d.id_pesanan = p.id_pesanan) AS nama_layanan
          FROM pesanan p
         WHERE COALESCE(NULLIF(p.token_nota, ''), p.id_pesanan::TEXT) IN ($phKeys)
           AND p.status_bayar <> 'lunas'
         ORDER BY p.id_pesanan ASC
    ");
    $stmtSub->execute($groupKeys);
    foreach ($stmtSub->fetchAll() as $sub) {
        $unpaidByGroup[$sub['group_key']][] = [
            'id'      => (int) $sub['id_pesanan'],
            'kode'    => (string) $sub['kode_pesanan'],
            'layanan' => (string) ($sub['nama_layanan'] ?: 'Laundry'),
            'sisa'    => (float) $sub['sisa_tagihan'],
        ];
    }
}

$flashSukses = $_SESSION['flash_sukses'] ?? null;
$flashError  = $_SESSION['flash_error'] ?? null;
unset($_SESSION['flash_sukses'], $_SESSION['flash_error']);

// Helper URL pagination (mempertahankan filter & per_page)
$buildUrl = fn(int $page, ?int $perPage = null) => $base . $listPath
    . '?page=' . max(1, $page)
    . '&per_page=' . ($perPage ?? $limit)
    . '&cari=' . urlencode($cari)
    . '&status=' . urlencode($filterStatus)
    . '&bayar=' . urlencode($filterBayar);

// Rentang jendela nomor halaman (maksimal 5 nomor)
$startPage = max(1, $halamanAktif - 2);
$endPage   = min($totalHalaman, $startPage + 4);
if ($endPage - $startPage < 4) {
    $startPage = max(1, $endPage - 4);
}

$statusLabels = [
    'diterima' => 'Diterima',
    'diproses' => 'Diproses',
    'selesai'  => 'Selesai',
    'diambil'  => 'Diambil',
];
$bayarLabels = [
    'belum_lunas' => 'Belum Lunas',
    'sebagian'    => 'Bayar Sebagian',
    'lunas'       => 'Lunas',
];
$adaFilterAktif = ($cari !== '' || $filterStatus !== '' || $filterBayar !== '');

$btnAksi        = 'inline-flex items-center justify-center px-3 py-1.5 text-xs font-medium rounded-lg border transition-colors cursor-pointer focus:outline-hidden';
$btnStatusClass = $btnAksi . ' text-fuchsia-700 bg-fuchsia-50 border-fuchsia-200 hover:bg-fuchsia-100 focus:ring-2 focus:ring-fuchsia-100';
$btnBayarClass  = $btnAksi . ' text-rose-600 bg-rose-50 border-rose-200 hover:bg-rose-100 focus:ring-2 focus:ring-rose-100';
$btnDetailClass = $btnAksi . ' text-[#0a5cc7] bg-white border-blue-300 hover:bg-blue-50 focus:ring-2 focus:ring-blue-100';

require_once __DIR__ . '/../includes/header.php';
?>

<?php if ($flashSukses): ?>
    <div id="alert-flash-sukses" role="alert"
         class="flex items-center gap-3 p-4 mb-5 text-sm text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-2xl shadow-xs">
        <svg class="w-4 h-4 shrink-0 text-emerald-600" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 20 20">
            <path d="M10 .5a9.5 9.5 0 1 0 9.5 9.5A9.51 9.51 0 0 0 10 .5Zm3.707 8.207-4 4a1 1 0 0 1-1.414 0l-2-2a1 1 0 0 1 1.414-1.414L9 10.586l3.293-3.293a1 1 0 0 1 1.414 1.414Z"/>
        </svg>
        <span class="font-medium"><?php echo e($flashSukses); ?></span>
        <button type="button" onclick="this.closest('[role=alert]').remove()" aria-label="Tutup"
                class="ms-auto -mx-1.5 -my-1.5 bg-emerald-50 text-emerald-500 rounded-lg focus:ring-2 focus:ring-emerald-400 p-1.5 hover:bg-emerald-100 inline-flex items-center justify-center h-8 w-8 transition-colors cursor-pointer">
            <svg class="w-3 h-3" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 14 14">
                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m1 1 6 6m0 0 6 6M7 7l6-6M7 7l-6 6"/>
            </svg>
        </button>
    </div>
<?php endif; ?>
<?php if ($flashError): ?>
    <div id="alert-flash-error" role="alert"
         class="flex items-center gap-3 p-4 mb-5 text-sm text-rose-800 bg-rose-50 border border-rose-200 rounded-2xl shadow-xs">
        <svg class="w-4 h-4 shrink-0 text-rose-600" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 20 20">
            <path d="M10 .5a9.5 9.5 0 1 0 9.5 9.5A9.51 9.51 0 0 0 10 .5ZM10 15a1 1 0 1 1 0-2 1 1 0 0 1 0 2Zm1-4a1 1 0 0 1-2 0V6a1 1 0 0 1 2 0v5Z"/>
        </svg>
        <span class="font-medium"><?php echo e($flashError); ?></span>
        <button type="button" onclick="this.closest('[role=alert]').remove()" aria-label="Tutup"
                class="ms-auto -mx-1.5 -my-1.5 bg-rose-50 text-rose-500 rounded-lg focus:ring-2 focus:ring-rose-400 p-1.5 hover:bg-rose-100 inline-flex items-center justify-center h-8 w-8 transition-colors cursor-pointer">
            <svg class="w-3 h-3" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 14 14">
                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m1 1 6 6m0 0 6 6M7 7l6-6M7 7l-6 6"/>
            </svg>
        </button>
    </div>
<?php endif; ?>

<!-- Toolbar Pencarian & Filter Flowbite -->
<form method="GET" action="<?php echo e($base . $listPath); ?>" id="form-filter-pesanan" class="flex flex-col lg:flex-row lg:items-center gap-3 mb-6">
    <input type="hidden" name="status" id="input-filter-status" value="<?php echo e($filterStatus); ?>">
    <input type="hidden" name="bayar" id="input-filter-bayar" value="<?php echo e($filterBayar); ?>">
    <input type="hidden" name="per_page" id="input-filter-per-page" value="<?php echo (int) $limit; ?>">

    <!-- Flowbite Searchbar + Tombol Cari Terpisah -->
    <div class="flex items-center gap-2 flex-1 min-w-0">
        <div class="relative flex-1 min-w-0">
            <label for="input-cari-pesanan" class="sr-only">Cari Nama Pelanggan atau Kode Pesanan</label>
            <div class="absolute inset-y-0 start-0 flex items-center ps-3.5 pointer-events-none text-slate-400">
                <svg class="w-4 h-4" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 20 20">
                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m19 19-4-4m0-7A7 7 0 1 1 1 8a7 7 0 0 1 14 0Z"/>
                </svg>
            </div>
            <input type="search"
                   id="input-cari-pesanan"
                   name="cari"
                   value="<?php echo e($cari); ?>"
                   placeholder="Cari Nama Pelanggan / Kode Pesanan / No. HP"
                   class="block w-full ps-10 pe-4 py-2.5 text-sm text-slate-800 bg-white border border-slate-200 rounded-xl shadow-xs placeholder-slate-400 focus:outline-hidden focus:border-[#0085ff] focus:ring-2 focus:ring-[#0085ff]/20 transition-colors">
        </div>
        <button type="submit"
                class="inline-flex items-center justify-center px-4 py-2.5 text-sm font-medium text-white bg-[#0085ff] hover:bg-[#0073de] focus:outline-hidden focus:ring-4 focus:ring-blue-100 rounded-xl shadow-xs whitespace-nowrap transition-colors cursor-pointer shrink-0">
            Cari
        </button>
    </div>

    <div class="flex flex-wrap items-center gap-2.5 shrink-0">
        <!-- Flowbite Dropdown Button: Status Cucian -->
        <div class="relative">
            <button id="dropdownStatusButton"
                    data-dropdown-toggle="dropdownStatusMenu"
                    type="button"
                    class="inline-flex items-center justify-between gap-2 min-w-[164px] px-4 py-2.5 text-sm font-medium rounded-xl border shadow-xs transition-colors cursor-pointer focus:outline-hidden focus:ring-2 focus:ring-[#0085ff]/20 <?php echo $filterStatus !== '' ? 'bg-blue-50/70 border-[#0085ff]/50 text-[#0a5cc7] hover:bg-blue-50' : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50 hover:text-slate-900'; ?>">
                <span class="truncate">
                    <?php echo $filterStatus !== '' ? e($statusLabels[$filterStatus]) : 'Status Cucian'; ?>
                </span>
                <svg class="w-2.5 h-2.5 text-slate-400 shrink-0" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 10 6">
                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m1 1 4 4 4-4"/>
                </svg>
            </button>
            <div id="dropdownStatusMenu"
                 class="z-20 hidden bg-white divide-y divide-slate-100 rounded-xl shadow-lg border border-slate-100 w-48 overflow-hidden">
                <ul class="py-1.5 text-sm text-slate-700 font-medium" aria-labelledby="dropdownStatusButton">
                    <li>
                        <button type="button"
                                onclick="pesananPilihStatus('')"
                                class="w-full text-left px-4 py-2 hover:bg-slate-50 hover:text-[#0085ff] flex items-center justify-between transition-colors cursor-pointer <?php echo $filterStatus === '' ? 'text-[#0085ff] bg-blue-50/60 font-semibold' : ''; ?>">
                            <span>Semua Status</span>
                            <?php if ($filterStatus === ''): ?>
                                <svg class="w-4 h-4 text-[#0085ff] shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            <?php endif; ?>
                        </button>
                    </li>
                    <?php foreach ($statusLabels as $v => $l): ?>
                        <li>
                            <button type="button"
                                    onclick="pesananPilihStatus('<?php echo e($v); ?>')"
                                    class="w-full text-left px-4 py-2 hover:bg-slate-50 hover:text-[#0085ff] flex items-center justify-between transition-colors cursor-pointer <?php echo $filterStatus === $v ? 'text-[#0085ff] bg-blue-50/60 font-semibold' : ''; ?>">
                                <span><?php echo e($l); ?></span>
                                <?php if ($filterStatus === $v): ?>
                                    <svg class="w-4 h-4 text-[#0085ff] shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                <?php endif; ?>
                            </button>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <!-- Flowbite Dropdown Button: Status Pembayaran -->
        <div class="relative">
            <button id="dropdownBayarButton"
                    data-dropdown-toggle="dropdownBayarMenu"
                    type="button"
                    class="inline-flex items-center justify-between gap-2 min-w-[186px] px-4 py-2.5 text-sm font-medium rounded-xl border shadow-xs transition-colors cursor-pointer focus:outline-hidden focus:ring-2 focus:ring-[#0085ff]/20 <?php echo $filterBayar !== '' ? 'bg-blue-50/70 border-[#0085ff]/50 text-[#0a5cc7] hover:bg-blue-50' : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50 hover:text-slate-900'; ?>">
                <span class="truncate">
                    <?php echo $filterBayar !== '' ? e($bayarLabels[$filterBayar]) : 'Status Pembayaran'; ?>
                </span>
                <svg class="w-2.5 h-2.5 text-slate-400 shrink-0" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 10 6">
                    <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m1 1 4 4 4-4"/>
                </svg>
            </button>
            <div id="dropdownBayarMenu"
                 class="z-20 hidden bg-white divide-y divide-slate-100 rounded-xl shadow-lg border border-slate-100 w-52 overflow-hidden">
                <ul class="py-1.5 text-sm text-slate-700 font-medium" aria-labelledby="dropdownBayarButton">
                    <li>
                        <button type="button"
                                onclick="pesananPilihBayar('')"
                                class="w-full text-left px-4 py-2 hover:bg-slate-50 hover:text-[#0085ff] flex items-center justify-between transition-colors cursor-pointer <?php echo $filterBayar === '' ? 'text-[#0085ff] bg-blue-50/60 font-semibold' : ''; ?>">
                            <span>Semua Pembayaran</span>
                            <?php if ($filterBayar === ''): ?>
                                <svg class="w-4 h-4 text-[#0085ff] shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            <?php endif; ?>
                        </button>
                    </li>
                    <?php foreach ($bayarLabels as $v => $l): ?>
                        <li>
                            <button type="button"
                                    onclick="pesananPilihBayar('<?php echo e($v); ?>')"
                                    class="w-full text-left px-4 py-2 hover:bg-slate-50 hover:text-[#0085ff] flex items-center justify-between transition-colors cursor-pointer <?php echo $filterBayar === $v ? 'text-[#0085ff] bg-blue-50/60 font-semibold' : ''; ?>">
                                <span><?php echo e($l); ?></span>
                                <?php if ($filterBayar === $v): ?>
                                    <svg class="w-4 h-4 text-[#0085ff] shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                <?php endif; ?>
                            </button>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <!-- Flowbite Reset Button -->
        <?php if ($adaFilterAktif): ?>
            <a href="<?php echo e($base . $listPath); ?>"
               class="inline-flex items-center justify-center px-4 py-2.5 text-sm font-medium text-white bg-rose-600 hover:bg-rose-700 focus:outline-hidden focus:ring-4 focus:ring-rose-200 rounded-xl shadow-xs whitespace-nowrap transition-colors shrink-0"
               title="Reset semua filter">Reset</a>
        <?php endif; ?>

        <!-- Tombol Pesanan Baru -->
        <a href="<?php echo e($base . $newOrderPath); ?>"
           class="inline-flex items-center justify-center gap-2 px-5 py-2.5 text-sm font-medium text-white bg-[#0085ff] hover:bg-[#0073de] focus:outline-hidden focus:ring-4 focus:ring-blue-100 rounded-xl shadow-sm shadow-[#0085ff]/25 whitespace-nowrap transition-colors shrink-0">
            <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
            </svg>
            <span>Pesanan Baru</span>
        </a>
    </div>
</form>

<!-- Flowbite Table -->
<div class="bg-white rounded-2xl shadow-xs border border-slate-200/80 mb-8">
    <div class="overflow-x-auto rounded-t-2xl <?php echo $totalPesanan === 0 ? 'rounded-b-2xl' : ''; ?>">
        <table class="w-full text-left text-sm text-slate-600 border-collapse">
            <thead class="bg-[#0085ff] text-white text-xs uppercase tracking-wider">
                <tr>
                    <th scope="col" class="py-4 px-6 font-semibold">Kode</th>
                    <th scope="col" class="py-4 px-6 font-semibold">Nama Pelanggan</th>
                    <th scope="col" class="py-4 px-6 font-semibold text-center">Progres Cucian</th>
                    <th scope="col" class="py-4 px-6 font-semibold text-center whitespace-nowrap">Status Pembayaran</th>
                    <th scope="col" class="py-4 px-6 font-semibold text-center">Update</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white">
                <?php if (empty($daftarPesanan)): ?>
                    <tr>
                        <td colspan="5" class="py-16 px-6 text-center">
                            <div class="mx-auto mb-3 w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center">
                                <svg class="w-6 h-6" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/>
                                </svg>
                            </div>
                            <p class="font-semibold text-slate-700 text-base">Tidak ada pesanan ditemukan</p>
                            <p class="text-xs text-slate-400 mt-1">Belum ada pesanan yang sesuai dengan kriteria pencarian atau filter aktif.</p>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($daftarPesanan as $row): ?>
                        <?php
                        $st         = strtolower($row['progres_cucian']);
                        $sb         = strtolower($row['status_pembayaran']);
                        $isLunas    = ($sb === 'lunas');
                        $isSebagian = ($sb === 'sebagian');
                        $sisaBayar  = (float) ($row['sisa_tagihan'] ?? $row['total_harga']);

                        $badgeProgres = match ($st) {
                            'diterima' => ['Diterima', 'border border-sky-200 text-sky-700 bg-sky-50'],
                            'diproses' => ['Diproses', 'border border-blue-200 text-blue-700 bg-blue-50'],
                            'selesai'  => ['Selesai',  'border border-indigo-200 text-indigo-700 bg-indigo-50'],
                            'diambil'  => ['Diambil',  'border border-emerald-200 text-emerald-700 bg-emerald-50'],
                            default    => [ucfirst($st), 'border border-slate-200 text-slate-600 bg-slate-50'],
                        };
                        $badgeBayar = match ($sb) {
                            'lunas'    => ['Lunas', 'border border-emerald-200 text-emerald-700 bg-emerald-50'],
                            'sebagian' => ['Bayar Sebagian', 'border border-sky-200 text-sky-700 bg-sky-50'],
                            default    => ['Belum Lunas', 'border border-amber-200 text-amber-700 bg-amber-50'],
                        };
                        ?>
                        <tr class="hover:bg-slate-50/80 transition-colors">
                            <td class="py-4 px-6 whitespace-nowrap font-semibold text-[#0a5cc7]">
                                <a href="<?php echo e($base . $detailPath); ?>?id=<?php echo (int) $row['id_pesanan']; ?>" class="hover:underline"><?php echo e($row['kode_pesanan']); ?></a>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap font-medium text-slate-800"><?php echo e($row['nama_pelanggan']); ?></td>
                            <td class="py-4 px-6 whitespace-nowrap text-center">
                                <span class="inline-flex items-center px-3.5 py-1 rounded-full text-xs font-medium <?php echo $badgeProgres[1]; ?>"><?php echo e($badgeProgres[0]); ?></span>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap text-center">
                                <span class="inline-flex items-center px-3.5 py-1 rounded-full text-xs font-medium <?php echo $badgeBayar[1]; ?>"><?php echo e($badgeBayar[0]); ?></span>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap text-center">
                                <div class="inline-flex items-center justify-center gap-2">
                                    <?php if ($isLunas && $st === 'diambil'): ?>
                                        <a href="<?php echo e($base . $detailPath); ?>?id=<?php echo (int) $row['id_pesanan']; ?>" class="<?php echo $btnDetailClass; ?>">Lihat Detail</a>
                                    <?php else: ?>
                                        <a href="<?php echo e($base . $detailPath); ?>?id=<?php echo (int) $row['id_pesanan']; ?>" class="<?php echo $btnStatusClass; ?>">Status</a>
                                        <?php if (!$isLunas): ?>
                                            <button type="button"
                                                    onclick="bukaModalBayar('<?php echo e($row['group_key']); ?>', <?php echo (int) $row['id_pesanan']; ?>, '<?php echo e($row['kode_pesanan']); ?>', '<?php echo e($row['nama_pelanggan']); ?>', <?php echo $sisaBayar; ?>)"
                                                    class="<?php echo $btnBayarClass; ?>">Bayar</button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPesanan > 0): ?>
        <!-- Flowbite Pagination with Dropdown -->
        <div class="flex flex-col md:flex-row items-center justify-between gap-4 px-6 py-4 border-t border-slate-100 bg-slate-50/50 rounded-b-2xl">
            <p class="text-xs sm:text-sm text-slate-500">
                Menampilkan <span class="font-semibold text-slate-900"><?php echo count($daftarPesanan); ?></span> dari <span class="font-semibold text-slate-900"><?php echo $totalPesanan; ?></span> pesanan
            </p>

            <nav aria-label="Navigasi Halaman Pesanan" class="flex flex-wrap items-center justify-center sm:justify-end gap-3">
                <!-- Flowbite Dropdown: Pilih Jumlah Baris per Halaman -->
                <div class="relative">
                    <button id="dropdownPerPageButton"
                            data-dropdown-toggle="dropdownPerPageMenu"
                            data-dropdown-placement="top"
                            type="button"
                            class="inline-flex items-center justify-between gap-2 px-3.5 h-9 text-xs font-medium text-slate-700 bg-white border border-slate-200 rounded-xl hover:bg-slate-50 hover:text-slate-900 focus:outline-hidden focus:ring-2 focus:ring-[#0085ff]/20 focus:border-[#0085ff] transition-colors cursor-pointer">
                        <span><?php echo (int) $limit; ?> / halaman</span>
                        <svg class="w-2.5 h-2.5 text-slate-400 shrink-0" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 10 6">
                            <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m1 1 4 4 4-4"/>
                        </svg>
                    </button>
                    <div id="dropdownPerPageMenu"
                         class="z-30 hidden bg-white divide-y divide-slate-100 rounded-xl shadow-lg border border-slate-100 w-36 overflow-hidden">
                        <ul class="py-1.5 text-xs text-slate-700 font-medium" aria-labelledby="dropdownPerPageButton">
                            <?php foreach ($allowedPerPage as $optPerPage): ?>
                                <li>
                                    <a href="<?php echo e($buildUrl(1, (int) $optPerPage)); ?>"
                                       class="flex items-center justify-between px-3.5 py-2 hover:bg-slate-50 hover:text-[#0085ff] transition-colors <?php echo $limit === (int) $optPerPage ? 'text-[#0085ff] bg-blue-50/60 font-semibold' : ''; ?>">
                                        <span><?php echo (int) $optPerPage; ?> baris</span>
                                        <?php if ($limit === (int) $optPerPage): ?>
                                            <svg class="w-3.5 h-3.5 text-[#0085ff] shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                        <?php endif; ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>

                <!-- Navigasi Nomor Halaman Flowbite (Sliding Window maks 5 nomor) -->
                <ul class="inline-flex -space-x-px text-xs font-medium">
                    <li>
                        <?php if ($halamanAktif > 1): ?>
                            <a href="<?php echo e($buildUrl($halamanAktif - 1)); ?>"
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
                            <?php if ($i === $halamanAktif): ?>
                                <span aria-current="page"
                                      class="flex items-center justify-center px-3.5 h-9 text-white font-semibold bg-[#0085ff] border border-[#0085ff] shadow-xs">
                                    <?php echo $i; ?>
                                </span>
                            <?php else: ?>
                                <a href="<?php echo e($buildUrl($i)); ?>"
                                   class="flex items-center justify-center px-3.5 h-9 leading-tight text-slate-600 bg-white border border-slate-200 hover:bg-slate-50 hover:text-slate-900 transition-colors">
                                    <?php echo $i; ?>
                                </a>
                            <?php endif; ?>
                        </li>
                    <?php endfor; ?>

                    <li>
                        <?php if ($halamanAktif < $totalHalaman): ?>
                            <a href="<?php echo e($buildUrl($halamanAktif + 1)); ?>"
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
            </nav>
        </div>
    <?php endif; ?>
</div>

<!-- Modal pembayaran -->
<style>
    .opsi-metode {
        position: relative;
        display: flex; align-items: center; justify-content: center;
        height: 56px; border: 2px solid #E5E7EB; border-radius: 20px;
        background: #FFFFFF; cursor: pointer; transition: border-color .15s;
        font-size: 15px; font-weight: 400; color: #334155;
    }
    .opsi-metode:hover { border-color: #CBD5E1; }
    .opsi-metode:has(input:checked) { border-color: #0085FF; }
    .opsi-metode input {
        position: absolute; opacity: 0; width: 1px; height: 1px; pointer-events: none;
    }
</style>

<div id="modalBayar" class="fixed inset-0 z-50 hidden bg-slate-900/40 backdrop-blur-xs items-center justify-center p-4">
    <div style="background:#FFFFFF; border-radius:28px; width:100%; max-width:520px; padding:28px; box-shadow:0 20px 50px rgba(15,23,42,.25);">

        <!-- Judul + tombol tutup -->
        <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:20px;">
            <h3 style="font-size:20px; font-weight:700; color:#1E293B; margin:0;">Konfirmasi Pembayaran</h3>
            <button type="button" onclick="tutupModalBayar()" aria-label="Tutup"
                    style="color:#94A3B8; background:none; border:0; cursor:pointer; padding:4px; display:flex;">
                <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="formModalBayar" action="<?php echo $base; ?>pesanan/bayar" method="post">
            <input type="hidden" name="csrf" value="<?php echo e(csrf_token()); ?>">
            <input type="hidden" name="id_pesanan" id="modalIdPesanan" value="">

            <!-- Ringkasan -->
            <div style="background:#F0F6FE; border-radius:18px; padding:20px 22px; margin-bottom:20px; display:flex; flex-direction:column; gap:12px;">
                <div style="display:flex; justify-content:space-between; align-items:center; font-size:15px;">
                    <span style="color:#64748B;">Kode Pesanan</span>
                    <span id="modalKodePesanan" style="font-weight:700; color:#0A7DE0;">-</span>
                </div>
                <div style="display:flex; justify-content:space-between; align-items:center; font-size:15px;">
                    <span style="color:#64748B;">Pelanggan</span>
                    <span id="modalNamaPelanggan" style="color:#0F172A;">-</span>
                </div>
                <div style="display:flex; justify-content:space-between; align-items:center; font-size:15px;">
                    <span style="color:#64748B;">Total Tagihan</span>
                    <span id="modalTotalHarga" style="font-weight:700; font-size:20px; color:#0A7DE0;">Rp 0</span>
                </div>
            </div>

            <!-- Pilihan sub-pesanan (muncul bila ada lebih dari 1 sub-pesanan belum lunas) -->
            <div id="modalSubWrap" style="display:none; margin-bottom:20px;">
                <p style="font-size:14px; font-weight:700; color:#334155; margin:0 0 10px;">Pilih Sub-Pesanan yang Dibayar</p>
                <div id="modalSubList" style="display:flex; flex-direction:column; gap:8px; max-height:160px; overflow-y:auto;"></div>
            </div>

            <!-- Metode pembayaran -->
            <p style="font-size:15px; font-weight:700; color:#334155; margin:0 0 12px;">Metode Pembayaran</p>
            <div style="display:flex; flex-direction:column; gap:12px; margin-bottom:28px;">
                <?php foreach (['tunai' => 'Tunai', 'qris' => 'QRIS', 'transfer' => 'Transfer'] as $v => $l): ?>
                    <label class="opsi-metode">
                        <input type="radio" name="metode" value="<?php echo $v; ?>" required>
                        <span><?php echo $l; ?></span>
                    </label>
                <?php endforeach; ?>
            </div>

            <!-- Aksi -->
            <div style="display:flex; align-items:center; justify-content:flex-end; gap:12px;">
                <button type="button" onclick="tutupModalBayar()"
                        style="padding:12px 20px; font-size:15px; color:#475569; background:none; border:0; cursor:pointer; border-radius:14px;">Batal</button>
                <button type="submit" id="btnSubmitModalBayar"
                        style="padding:14px 28px; font-size:15px; font-weight:500; color:#FFFFFF; background:#0085FF; border:0; cursor:pointer; border-radius:14px;">Konfirmasi Lunas</button>
            </div>
        </form>
    </div>
</div>

<script>
    function pesananPilihStatus(val) {
        const input = document.getElementById('input-filter-status');
        const form = document.getElementById('form-filter-pesanan');
        if (input && form) {
            input.value = val;
            form.submit();
        }
    }

    function pesananPilihBayar(val) {
        const input = document.getElementById('input-filter-bayar');
        const form = document.getElementById('form-filter-pesanan');
        if (input && form) {
            input.value = val;
            form.submit();
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        // Fallback interaktif dropdown hanya jika Flowbite JS tidak aktif
        if (typeof window.FlowbiteInstances === 'undefined') {
            const pairs = [
                ['dropdownStatusButton', 'dropdownStatusMenu', 'top-full mt-1.5 start-0'],
                ['dropdownBayarButton', 'dropdownBayarMenu', 'top-full mt-1.5 start-0'],
                ['dropdownPerPageButton', 'dropdownPerPageMenu', 'bottom-full mb-1.5 end-0']
            ];
            const menus = [];

            pairs.forEach(function (pair) {
                const btn = document.getElementById(pair[0]);
                const menu = document.getElementById(pair[1]);
                if (!btn || !menu) return;
                menu.classList.add('absolute', ...pair[2].split(' '));
                menus.push(menu);

                btn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    menus.forEach(function (m) {
                        if (m !== menu) m.classList.add('hidden');
                    });
                    menu.classList.toggle('hidden');
                });

                document.addEventListener('click', function (e) {
                    if (!btn.contains(e.target) && !menu.contains(e.target)) {
                        menu.classList.add('hidden');
                    }
                });
            });

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') {
                    menus.forEach(function (m) { m.classList.add('hidden'); });
                }
            });
        }
    });

    const UNPAID_BY_GROUP = <?php echo json_encode($unpaidByGroup, JSON_UNESCAPED_UNICODE); ?>;
    const escHtml = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

    function hitungTotalModalBayar() {
        const checks = [...document.querySelectorAll('#modalSubList input[name="id_pesanan_list[]"]')];
        if (checks.length === 0) return;
        let total = 0;
        let terpilih = 0;
        checks.forEach(cb => {
            if (cb.checked) {
                total += parseFloat(cb.dataset.sisa) || 0;
                terpilih++;
            }
        });
        document.getElementById('modalTotalHarga').textContent = 'Rp ' + Math.round(total).toLocaleString('id-ID');
        const btn = document.getElementById('btnSubmitModalBayar');
        btn.disabled = terpilih === 0;
        btn.style.opacity = terpilih === 0 ? '0.5' : '1';
    }

    function bukaModalBayar(groupKey, id, kode, nama, total) {
        const items = UNPAID_BY_GROUP[groupKey] || [];
        document.getElementById('modalIdPesanan').value = items.length === 1 ? items[0].id : id;
        document.getElementById('modalKodePesanan').textContent = kode;
        document.getElementById('modalNamaPelanggan').textContent = nama;
        document.getElementById('modalTotalHarga').textContent = 'Rp ' + Math.round(Number(total)).toLocaleString('id-ID');
        document.querySelectorAll('#modalBayar input[name="metode"]').forEach(r => r.checked = false);

        const subWrap = document.getElementById('modalSubWrap');
        const subList = document.getElementById('modalSubList');
        const btn = document.getElementById('btnSubmitModalBayar');
        btn.disabled = false;
        btn.style.opacity = '1';

        if (items.length > 1) {
            subList.innerHTML = items.map(it => `
                <label style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 14px;border:1.5px solid #E2E8F0;border-radius:14px;cursor:pointer;font-size:13px;background:#fff;">
                    <span style="display:flex;align-items:center;gap:10px;">
                        <input type="checkbox" name="id_pesanan_list[]" value="${it.id}" data-sisa="${it.sisa}" checked onchange="hitungTotalModalBayar()" style="width:16px;height:16px;accent-color:#0085FF;cursor:pointer;">
                        <span><strong style="color:#0A7DE0;">${escHtml(it.kode)}</strong> · ${escHtml(it.layanan)}</span>
                    </span>
                    <span style="font-weight:700;color:#0F172A;white-space:nowrap;">Rp ${Math.round(it.sisa).toLocaleString('id-ID')}</span>
                </label>
            `).join('');
            subWrap.style.display = 'block';
            hitungTotalModalBayar();
        } else {
            subList.innerHTML = '';
            subWrap.style.display = 'none';
        }

        const m = document.getElementById('modalBayar');
        m.classList.remove('hidden');
        m.classList.add('flex');
    }
    function tutupModalBayar() {
        const m = document.getElementById('modalBayar');
        m.classList.add('hidden');
        m.classList.remove('flex');
    }
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>