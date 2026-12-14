<?php
$title = 'Daftar Pesanan';
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';

$listPath     = 'pesanan';
$detailPath   = 'pesanan/detail';
$newOrderPath = 'pesanan/tambah';

$breadcrumb = [
    ['label' => 'Pesanan', 'url' => $listPath],
    ['label' => 'Daftar Pesanan', 'url' => ''],
];

// Filter & pencarian
$cari         = trim($_GET['cari'] ?? '');
$filterStatus = trim($_GET['status'] ?? '');
$filterBayar  = trim($_GET['bayar'] ?? '');

// Pagination (5 baris per halaman, sesuai desain)
$halamanAktif = max(1, (int) ($_GET['page'] ?? 1));
$limit        = 5;
$offset       = ($halamanAktif - 1) * $limit;

$sqlWhere = " WHERE 1=1";
$params = [];

if ($cari !== '') {
    $sqlWhere .= " AND (g.kode_pesanan ILIKE :cari OR g.semua_kode ILIKE :cari OR g.nama_pelanggan ILIKE :cari OR g.no_telepon ILIKE :cari)";
    $params['cari'] = '%' . $cari . '%';
}
if ($filterStatus !== '' && in_array($filterStatus, ['diterima', 'diproses', 'selesai', 'diambil'], true)) {
    $sqlWhere .= " AND g.progres_cucian = :status";
    $params['status'] = $filterStatus;
}
if ($filterBayar !== '' && in_array($filterBayar, ['lunas', 'sebagian', 'belum_lunas'], true)) {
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
     LIMIT {$limit} OFFSET {$offset}
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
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

// URL pagination
$qs = fn(int $page) => $base . $listPath . '?page=' . $page
    . '&cari=' . urlencode($cari) . '&status=' . urlencode($filterStatus) . '&bayar=' . urlencode($filterBayar);

$btnAksi = 'inline-flex items-center justify-center px-3 py-1.5 text-xs font-normal rounded-lg transition-colors';
$btnStatusStyle = 'color: #A21CAF; background-color: #FDF4FF; border: 1px solid #F0ABFC;';
$btnBayarStyle  = 'color: #DC2626; background-color: #FEF2F2; border: 1px solid #FCA5A5;';
$btnNotaStyle   = 'color: #0A5CC7; background-color: #FFFFFF; border: 1px solid #60A5FA;';

require_once __DIR__ . '/../includes/header.php';
?>

<?php if ($flashSukses): ?>
    <div class="mb-5 p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm rounded-2xl flex items-center justify-between shadow-xs">
        <span><?php echo e($flashSukses); ?></span>
        <button type="button" onclick="this.parentElement.remove()" class="text-emerald-500 hover:text-emerald-700 font-bold">&times;</button>
    </div>
<?php endif; ?>
<?php if ($flashError): ?>
    <div class="mb-5 p-4 bg-rose-50 border border-rose-200 text-rose-800 text-sm rounded-2xl flex items-center justify-between shadow-xs">
        <span><?php echo e($flashError); ?></span>
        <button type="button" onclick="this.parentElement.remove()" class="text-rose-500 hover:text-rose-700 font-bold">&times;</button>
    </div>
<?php endif; ?>

<!-- Pencarian | Status Cucian | Status Pembayaran | + Pesanan Baru -->
<?php
$styleKotak  = 'height: 40px; background-color: #FFFFFF; border: 1px solid #E5E7EB; border-radius: 12px; box-shadow: 0 1px 2px rgba(0,0,0,0.04); font-size: 14px; color: #1F2937; outline: none; box-sizing: border-box;';
$styleSelect = $styleKotak . ' appearance: none; -webkit-appearance: none; -moz-appearance: none; padding: 0 40px 0 16px; cursor: pointer; font-weight: 400;';
$iconChevron = '<svg width="16" height="16" fill="none" stroke="#6B7280" stroke-width="2" viewBox="0 0 24 24" style="display:block;"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>';
?>
<form method="get" action="<?php echo $base . $listPath; ?>" style="display: flex; flex-wrap: wrap; align-items: center; gap: 14px; margin-bottom: 24px;">

    <!-- Pencarian -->
    <div style="position: relative; width: 373px; max-width: 100%; flex: 0 1 373px;">
        <div style="position: absolute; top: 0; bottom: 0; left: 14px; display: flex; align-items: center; pointer-events: none;">
            <svg width="16" height="16" fill="none" stroke="#9CA3AF" stroke-width="2" viewBox="0 0 24 24" style="display:block;"><circle cx="11" cy="11" r="8"/><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35"/></svg>
        </div>
        <input type="text" name="cari" value="<?php echo e($cari); ?>" placeholder="Cari Nama Pelanggan / Kode Pesanan"
               style="<?php echo $styleKotak; ?> width: 100%; padding: 0 40px 0 40px;">
        <div style="position: absolute; top: 0; bottom: 0; right: 14px; display: flex; align-items: center; pointer-events: none;"><?php echo $iconChevron; ?></div>
    </div>

    <!-- Status Cucian -->
    <div style="position: relative; width: 158px; flex: 0 0 158px;">
        <select name="status" onchange="this.form.submit()" style="<?php echo $styleSelect; ?> width: 100%;">
            <option value="">Status Cucian</option>
            <?php foreach (['diterima' => 'Diterima', 'diproses' => 'Diproses', 'selesai' => 'Selesai', 'diambil' => 'Diambil'] as $v => $l): ?>
                <option value="<?php echo $v; ?>" <?php echo $filterStatus === $v ? 'selected' : ''; ?>><?php echo $l; ?></option>
            <?php endforeach; ?>
        </select>
        <div style="position: absolute; top: 0; bottom: 0; right: 14px; display: flex; align-items: center; pointer-events: none;"><?php echo $iconChevron; ?></div>
    </div>

    <!-- Status Pembayaran -->
    <div style="position: relative; min-width: 205px; flex: 0 0 auto;">
        <select name="bayar" onchange="this.form.submit()" style="<?php echo $styleSelect; ?> width: 100%; white-space: nowrap;">
            <option value="">Status Pembayaran</option>
            <option value="belum_lunas" <?php echo $filterBayar === 'belum_lunas' ? 'selected' : ''; ?>>Belum Lunas</option>
            <option value="sebagian" <?php echo $filterBayar === 'sebagian' ? 'selected' : ''; ?>>Bayar Sebagian</option>
            <option value="lunas" <?php echo $filterBayar === 'lunas' ? 'selected' : ''; ?>>Lunas</option>
        </select>
        <div style="position: absolute; top: 0; bottom: 0; right: 14px; display: flex; align-items: center; pointer-events: none;"><?php echo $iconChevron; ?></div>
    </div>

    <?php if ($cari !== '' || $filterStatus !== '' || $filterBayar !== ''): ?>
        <a href="<?php echo $base . $listPath; ?>" style="height: 40px; display: inline-flex; align-items: center; padding: 0 12px; font-size: 14px; font-weight: 600; color: #F43F5E; white-space: nowrap; box-sizing: border-box;">Reset</a>
    <?php endif; ?>

    <!-- Tombol Pesanan Baru -->
    <a href="<?php echo $base . $newOrderPath; ?>"
       style="margin-left: auto; height: 40px; display: inline-flex; align-items: center; gap: 8px; padding: 0 22px; background-color: #0085FF; color: #FFFFFF; font-size: 14px; font-weight: 500; border-radius: 12px; box-shadow: 0 2px 6px rgba(0,133,255,0.25); white-space: nowrap; box-sizing: border-box;">
        <svg width="16" height="16" fill="none" stroke="#FFFFFF" stroke-width="2.5" viewBox="0 0 24 24" style="display:block;"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
        <span>Pesanan Baru</span>
    </a>
</form>

<!-- Tabel -->
<div class="bg-white rounded-2xl shadow-xs border border-slate-100 overflow-hidden mb-8">
    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm text-slate-600 border-collapse">
            <thead class="bg-[#0085ff] text-white text-sm">
                <tr>
                    <th scope="col" class="py-4 px-6 font-medium">Kode</th>
                    <th scope="col" class="py-4 px-6 font-medium">Nama Pelanggan</th>
                    <th scope="col" class="py-4 px-6 font-medium text-center">Progres Cucian</th>
                    <th scope="col" class="py-4 px-6 font-medium text-center whitespace-nowrap">Status Pembayaran</th>
                    <th scope="col" class="py-4 px-6 font-medium text-center">Update</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white">
                <?php if (empty($daftarPesanan)): ?>
                    <tr>
                        <td colspan="5" class="py-16 text-center text-slate-400">
                            <p class="font-medium text-slate-600 text-base">Tidak ada pesanan ditemukan</p>
                            <p class="text-xs text-slate-400 mt-1">Belum ada pesanan yang sesuai dengan filter pencarian.</p>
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
                            'diterima' => ['Diterima', 'border border-blue-200 text-sky-600 bg-sky-50'],
                            'diproses' => ['Diproses', 'border border-blue-200 text-sky-600 bg-sky-50'],
                            'selesai'  => ['Selesai',  'border border-blue-300 text-blue-700 bg-blue-50'],
                            'diambil'  => ['Diambil',  'border border-emerald-200 text-emerald-700 bg-emerald-50'],
                            default    => [ucfirst($st), 'border border-slate-200 text-slate-600 bg-slate-50'],
                        };
                        $badgeBayar = match ($sb) {
                            'lunas'    => ['Lunas', 'border border-emerald-200 text-emerald-700 bg-emerald-50'],
                            'sebagian' => ['Bayar Sebagian', 'border border-blue-200 text-sky-700 bg-sky-50'],
                            default    => ['Belum Lunas', 'border border-amber-200 text-amber-600 bg-amber-50'],
                        };
                        ?>
                        <tr class="hover:bg-slate-50/60 transition-colors">
                            <td class="py-4 px-6 whitespace-nowrap font-medium text-[#0a5cc7]">
                                <a href="<?php echo $base . $detailPath; ?>?id=<?php echo (int) $row['id_pesanan']; ?>" class="hover:underline"><?php echo e($row['kode_pesanan']); ?></a>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap font-medium text-slate-800"><?php echo e($row['nama_pelanggan']); ?></td>
                            <td class="py-4 px-6 whitespace-nowrap text-center">
                                <span class="inline-block px-5 py-1 rounded-full text-xs font-medium <?php echo $badgeProgres[1]; ?>"><?php echo $badgeProgres[0]; ?></span>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap text-center">
                                <span class="inline-block px-5 py-1 rounded-full text-xs font-medium <?php echo $badgeBayar[1]; ?>"><?php echo $badgeBayar[0]; ?></span>
                            </td>
                            <td class="py-4 px-6 whitespace-nowrap text-center">
                                <div class="inline-flex items-center justify-center gap-2">
                                    <?php if ($isLunas && $st === 'diambil'): ?>
                                        <a href="<?php echo $base; ?>pesanan/nota?id=<?php echo (int) $row['id_pesanan']; ?>" class="<?php echo $btnAksi; ?>" style="<?php echo $btnNotaStyle; ?>">Lihat Nota</a>
                                    <?php else: ?>
                                        <a href="<?php echo $base . $detailPath; ?>?id=<?php echo (int) $row['id_pesanan']; ?>" class="<?php echo $btnAksi; ?>" style="<?php echo $btnStatusStyle; ?>">Status</a>
                                        <?php if ($isLunas): ?>
                                            <a href="<?php echo $base; ?>pesanan/nota?id=<?php echo (int) $row['id_pesanan']; ?>" class="<?php echo $btnAksi; ?>" style="<?php echo $btnNotaStyle; ?>">Lihat Nota</a>
                                        <?php else: ?>
                                            <?php if ($isSebagian): ?>
                                                <a href="<?php echo $base; ?>pesanan/nota?id=<?php echo (int) $row['id_pesanan']; ?>" class="<?php echo $btnAksi; ?>" style="<?php echo $btnNotaStyle; ?>">Lihat Nota</a>
                                            <?php endif; ?>
                                            <button type="button"
                                                    onclick="bukaModalBayar('<?php echo e($row['group_key']); ?>', <?php echo (int) $row['id_pesanan']; ?>, '<?php echo e($row['kode_pesanan']); ?>', '<?php echo e($row['nama_pelanggan']); ?>', <?php echo $sisaBayar; ?>)"
                                                    class="<?php echo $btnAksi; ?>" style="<?php echo $btnBayarStyle; ?>">Bayar</button>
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
        <div class="flex flex-wrap items-center justify-between gap-3 px-6 py-4 border-t border-slate-100 bg-slate-50/50 text-xs text-slate-500">
            <span>Menampilkan <strong class="text-slate-700"><?php echo count($daftarPesanan); ?></strong> dari <strong class="text-slate-700"><?php echo $totalPesanan; ?></strong> pesanan</span>
            <div class="flex items-center gap-1.5">
                <?php if ($halamanAktif > 1): ?>
                    <a href="<?php echo $qs($halamanAktif - 1); ?>" class="px-3 py-1.5 bg-white border border-slate-200 text-slate-600 rounded-lg hover:bg-slate-50 transition-colors">Sebelumnya</a>
                <?php else: ?>
                    <span class="px-3 py-1.5 bg-slate-50 border border-slate-200 text-slate-300 rounded-lg">Sebelumnya</span>
                <?php endif; ?>

                <?php for ($i = 1; $i <= $totalHalaman; $i++): ?>
                    <?php if ($i === $halamanAktif): ?>
                        <span class="px-3 py-1.5 bg-[#0085ff] text-white font-semibold rounded-lg"><?php echo $i; ?></span>
                    <?php else: ?>
                        <a href="<?php echo $qs($i); ?>" class="px-3 py-1.5 bg-white border border-slate-200 text-slate-600 rounded-lg hover:bg-slate-50 transition-colors"><?php echo $i; ?></a>
                    <?php endif; ?>
                <?php endfor; ?>

                <?php if ($halamanAktif < $totalHalaman): ?>
                    <a href="<?php echo $qs($halamanAktif + 1); ?>" class="px-3 py-1.5 bg-white border border-slate-200 text-slate-600 rounded-lg hover:bg-slate-50 transition-colors">Berikutnya</a>
                <?php else: ?>
                    <span class="px-3 py-1.5 bg-slate-50 border border-slate-200 text-slate-300 rounded-lg">Berikutnya</span>
                <?php endif; ?>
            </div>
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