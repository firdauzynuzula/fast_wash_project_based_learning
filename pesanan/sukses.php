<?php
$title = 'Pesanan Dibuat';
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/whatsapp.php';
require_once __DIR__ . '/_nota_thermal_partial.php';

// Otorisasi peran: hanya pemilik dan karyawan (serta alias sesi lama 'admin')
$role = $_SESSION['role'] ?? '';
if (!in_array($role, ['pemilik', 'karyawan', 'admin'], true)) {
    header('Location: ' . $base);
    exit;
}

// Mendukung ?ids=1,2,3 (banyak pesanan) maupun ?id=1
$raw = $_GET['ids'] ?? ($_GET['id'] ?? '');
$ids = array_values(array_filter(array_map('intval', explode(',', (string) $raw)), fn($v) => $v > 0));

if (!$ids) {
    header('Location: ' . $base . 'pesanan');
    exit;
}

$placeholders = implode(',', array_fill(0, count($ids), '?'));
$stmt = $pdo->prepare(
    "SELECT p.id_pesanan, p.kode_pesanan, p.total_harga,
            p.status, p.status_bayar, p.catatan, p.tanggal_pesan, p.estimasi_selesai, p.token_nota,
            pl.nama AS nama_pelanggan, pl.no_telepon AS no_pelanggan,
            u.nama AS nama_karyawan,
            (SELECT string_agg(l.nama_layanan, ', ')
               FROM detail_pesanan d JOIN layanan l ON l.id_layanan = d.id_layanan
              WHERE d.id_pesanan = p.id_pesanan) AS nama_layanan,
            (SELECT COALESCE(SUM(d.qty), 0) FROM detail_pesanan d WHERE d.id_pesanan = p.id_pesanan) AS total_qty
       FROM pesanan p
       JOIN pelanggan pl ON pl.id_pelanggan = p.id_pelanggan
       LEFT JOIN pengguna u ON u.id_pengguna = p.id_pengguna
      WHERE p.id_pesanan IN ($placeholders)
      ORDER BY p.id_pesanan ASC"
);
$stmt->execute($ids);
$daftar = $stmt->fetchAll();

if (!$daftar) {
    header('Location: ' . $base . 'pesanan');
    exit;
}

$notaData = pesanan_siapkan_data_nota_thermal($pdo, $daftar);

$idsParam      = implode(',', array_map(fn($r) => (int) $r['id_pesanan'], $daftar));
$linkWa        = (string) ($notaData['linkWa'] ?? '');
$hasWa         = (bool) ($notaData['hasWa'] ?? ($linkWa !== ''));
$waCloudResult = null;
if (!empty($_SESSION['pesanan_baru_auto_wa'])) {
    $sessionAutoIds = trim((string) $_SESSION['pesanan_baru_auto_wa']);
    unset($_SESSION['pesanan_baru_auto_wa']);
    if ($hasWa && $sessionAutoIds === $idsParam) {
        $waCloudResult = kirim_whatsapp_cloud(
            (string) ($notaData['noWa'] ?? ''),
            (string) ($notaData['pesanWa'] ?? ''),
            [
                (string) ($notaData['kodeInduk'] ?? ''),
                (string) ($notaData['pesananPertama']['nama_pelanggan'] ?? ''),
                (string) ($notaData['statusBayarLabel'] ?? ''),
                'Rp ' . number_format((float) ($notaData['totalHarga'] ?? 0), 0, ',', '.'),
                (string) ($notaData['urlNota'] ?? ''),
            ]
        );
    }
}

// Halaman rincian menampilkan semua pesanan dalam transaksi yang sama
$linkLihat = $base . 'pesanan/detail?id=' . (int) $daftar[0]['id_pesanan'];

$breadcrumb = [
    ['label' => 'Pesanan', 'url' => 'pesanan'],
    ['label' => 'Pesanan Baru', 'url' => 'pesanan/tambah'],
    ['label' => 'Pesanan Dibuat', 'url' => ''],
];

require_once __DIR__ . '/../includes/header.php';
?>

<style>
    .sk-wrap { display: flex; justify-content: center; padding: 40px 0 48px; }
    .sk-card { background: #fff; border-radius: 28px; width: 100%; max-width: 480px; box-sizing: border-box; padding: 40px 40px 36px; text-align: center; box-shadow: 0 1px 3px rgba(15,23,42,.05); }
    .sk-ico { width: 52px; height: 52px; border-radius: 50%; background: #BFE6FF; margin: 0 auto; display: flex; align-items: center; justify-content: center; }
    .sk-title { font-size: 26px; font-weight: 700; color: #0A2A5E; margin: 20px 0 0; }
    .sk-info { margin-top: 10px; }
    .sk-info p { font-size: 12px; color: #6B7280; margin: 0 0 4px; line-height: 1.5; }
    .sk-ilu { display: flex; justify-content: center; margin: 26px 0 28px; }
    .sk-btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; width: 100%; box-sizing: border-box; padding: 14px 16px; border-radius: 12px; font-size: 14px; text-align: center; text-decoration: none; font-family: inherit; cursor: pointer; }
    .sk-btn-lihat { background: #0085FF; color: #fff; font-weight: 600; border: 0; }
    .sk-btn-lihat:hover { background: #0070D8; }
    .sk-btn-baru { background: #CFE8FF; color: #0A3D8F; font-weight: 500; margin-top: 12px; border: 0; }
    .sk-btn-baru:hover { background: #BFE0FF; }
    .sk-print-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 12px; }
    .sk-btn-cetak { background: #fff; color: #0085FF; border: 1px solid #93C5FD; font-weight: 600; font-size: 13px; padding: 12px 10px; }
    .sk-btn-cetak:hover { background: #EFF6FF; }
    .sk-btn-wa { background: #16A34A; color: #fff; font-weight: 600; margin-top: 12px; border: 0; }
    .sk-btn-wa:hover { background: #15803D; }
    .sk-wa-notice { margin-top: 12px; padding: 10px 12px; border-radius: 10px; background: #FFFBEB; border: 1px solid #FCD34D; color: #92400E; font-size: 12px; line-height: 1.45; text-align: left; }
    .sk-wa-success { margin-top: 12px; padding: 10px 12px; border-radius: 10px; background: #ECFDF5; border: 1px solid #6EE7B7; color: #065F46; font-size: 12px; line-height: 1.45; text-align: left; }
    .sk-wa-empty { margin-top: 12px; font-size: 12px; color: #6B7280; }
    @media (max-width: 520px) {
        .sk-card { padding: 32px 22px 28px; }
        .sk-print-grid { grid-template-columns: 1fr; }
    }
</style>

<?php pesanan_render_style_thermal('.sk-wrap, .sk-card, .sk-wrap::before, .sk-wrap::after'); ?>

<div class="sk-wrap">
    <div class="sk-card no-print">

        <!-- Ikon centang -->
        <div class="sk-ico">
            <svg width="26" height="26" fill="none" stroke="#0085FF" stroke-width="3" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round" style="display:block;">
                <path d="M5 13l4 4L19 7"/>
            </svg>
        </div>

        <h1 class="sk-title">Pesanan dibuat</h1>

        <div class="sk-info">
            <?php foreach ($daftar as $d): ?>
                <p>
                    <?php echo e((string) $d['kode_pesanan']); ?> for <?php echo e((string) $d['nama_pelanggan']); ?>
                    | <?php echo e((string) ($d['nama_layanan'] ?: '-')); ?>
                    | <?php echo (float) $d['total_qty']; ?> kg
                    | Rp <?php echo number_format((float) $d['total_harga'], 0, '.', ','); ?>
                </p>
            <?php endforeach; ?>
        </div>

        <!-- Ilustrasi -->
        <div class="sk-ilu">
            <svg width="150" height="110" viewBox="0 0 160 120" fill="none" xmlns="http://www.w3.org/2000/svg">
                <rect x="30" y="14" width="84" height="88" rx="10" fill="#F0F9FF" stroke="#93C5FD" stroke-width="2"/>
                <rect x="30" y="14" width="84" height="12" rx="3" fill="#E0F2FE"/>
                <circle cx="72" cy="62" r="26" fill="#FFFFFF" stroke="#93C5FD" stroke-width="3"/>
                <circle cx="72" cy="62" r="19" fill="#0085FF"/>
                <circle cx="72" cy="62" r="9" fill="#2563EB"/>
                <circle cx="44" cy="21" r="2.5" fill="#38BDF8"/>
                <circle cx="52" cy="21" r="2.5" fill="#F472B6"/>
                <path d="M116 66h26l-3 34a4 4 0 01-4 3h-12a4 4 0 01-4-3z" fill="#38BDF8" stroke="#0EA5E9" stroke-width="2"/>
                <ellipse cx="129" cy="66" rx="15" ry="4" fill="#BAE6FD"/>
                <path d="M12 98h22" stroke="#34D399" stroke-width="3" stroke-linecap="round"/>
                <path d="M22 98c-6-8-2-16 2-22 4 6 8 14 2 22" fill="#4ADE80"/>
                <path d="M118 50l8-22 8 22z" fill="#F87171"/>
            </svg>
        </div>

        <a href="<?php echo e($linkLihat); ?>" class="sk-btn sk-btn-lihat">Lihat Pesanan</a>
        <a href="<?php echo e($base); ?>pesanan/tambah" class="sk-btn sk-btn-baru">Buat Pesanan Baru</a>

        <div class="sk-print-grid">
            <button type="button" id="btnCetakLabel" class="sk-btn sk-btn-cetak" onclick="bukaModalLabelCucian()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                <span>Cetak Nota Cucian</span>
            </button>
            <button type="button" id="btnCetakPelanggan" class="sk-btn sk-btn-cetak" onclick="bukaModalThermal()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                <span>Cetak Nota Pelanggan</span>
            </button>
        </div>

        <?php if ($hasWa && $linkWa !== ''): ?>
            <?php if (is_array($waCloudResult)): ?>
                <?php if (!empty($waCloudResult['sent'])): ?>
                    <div class="sk-wa-success" role="status" aria-live="polite">
                        <strong>WhatsApp otomatis terkirim</strong> ke +<?php echo e((string) ($notaData['noWa'] ?? '')); ?> via Meta Cloud API.
                    </div>
                <?php elseif (!empty($waCloudResult['configured'])): ?>
                    <div class="sk-wa-notice" role="status" aria-live="polite">
                        <strong>Pengiriman otomatis WhatsApp Cloud API gagal:</strong> <?php echo e((string) ($waCloudResult['message'] ?? 'Terjadi kesalahan.')); ?> Silakan kirim manual lewat tombol di bawah.
                    </div>
                <?php endif; ?>
            <?php endif; ?>
            <a id="btnKirimWa" href="<?php echo e($linkWa); ?>" target="_blank" rel="noopener noreferrer" class="sk-btn sk-btn-wa">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12.031 2c-5.516 0-9.969 4.453-9.969 9.969 0 1.766.469 3.484 1.344 5l-1.406 5.156 5.281-1.375c1.469.797 3.109 1.219 4.75 1.219 5.516 0 9.969-4.453 9.969-9.969S17.547 2 12.031 2zm0 18.281c-1.484 0-2.938-.391-4.219-1.141l-.313-.188-3.125.813.844-3.047-.203-.313a8.268 8.268 0 0 1-1.266-4.438c0-4.578 3.719-8.297 8.281-8.297 4.578 0 8.297 3.719 8.297 8.297 0 4.563-3.719 8.297-8.297 8.297zm4.547-6.219c-.25-.125-1.469-.719-1.703-.813-.219-.078-.391-.125-.547.125-.172.25-.641.813-.781.969-.141.172-.297.188-.547.063-.25-.125-1.047-.391-2-1.234-.734-.656-1.234-1.469-1.375-1.719-.141-.25-.016-.391.109-.516.109-.109.25-.297.375-.438.125-.141.172-.25.25-.406.078-.172.047-.313-.016-.438-.063-.125-.547-1.344-.766-1.844-.203-.484-.406-.422-.547-.422h-.469c-.172 0-.438.063-.656.313-.234.25-.875.859-.875 2.078 0 1.234.891 2.422 1.016 2.594.125.172 1.75 2.672 4.25 3.75.594.25 1.063.406 1.422.516.594.188 1.141.156 1.563.094.484-.078 1.469-.609 1.688-1.188.203-.578.203-1.078.141-1.188-.063-.109-.234-.172-.484-.297z"/></svg>
                <span>Kirim Nota ke WhatsApp</span>
            </a>
        <?php else: ?>
            <p class="sk-wa-empty">Nomor WhatsApp pelanggan belum tersedia.</p>
        <?php endif; ?>
    </div>
</div>

<!-- Modal Pratinjau & Area Cetak Nota Cucian (Label Keranjang Thermal 80mm Terpusat) -->
<div id="modalLabelCucian" class="th-overlay" onclick="if (event.target === this) tutupModalLabelCucian()">
    <div class="th-dialog" role="dialog" aria-modal="true" aria-labelledby="modalCucianTitle">
        <div class="th-dialog-head">
            <h3 id="modalCucianTitle" class="th-dialog-title">Pratinjau Nota Cucian (Thermal)</h3>
            <button type="button" class="th-dialog-close" onclick="tutupModalLabelCucian()" aria-label="Tutup">
                <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <div class="th-dialog-body">
            <section id="cucian-print-area" aria-label="Nota Cucian / Label Keranjang Thermal Fast Wash">
                <?php foreach ($daftar as $d): ?>
                    <?php
                    $sbRaw = strtolower((string) ($d['status_bayar'] ?? 'belum_lunas'));
                    $statusBayarLabel = $sbRaw === 'lunas' ? 'LUNAS' : ($sbRaw === 'sebagian' ? 'BAYAR SEBAGIAN' : 'BELUM LUNAS');
                    $catatanLabel     = trim((string) ($d['catatan'] ?? ''));
                    $namaKasir        = trim((string) ($d['nama_karyawan'] ?? '')) ?: '-';
                    $tanggalCetak     = date('d/m/Y H:i', strtotime((string) ($d['tanggal_pesan'] ?? 'now')));
                    $qtyFormat        = rtrim(rtrim(number_format((float) $d['total_qty'], 2, '.', ''), '0'), '.');
                    ?>
                    <article class="cucian-label-sheet">
                        <div class="th-center">
                            <div class="th-logo-wrap" style="color:#000000;">
                                <svg style="width:34px;height:34px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <rect x="4" y="2.5" width="16" height="19" rx="3"/>
                                    <circle cx="12" cy="13.5" r="4.5"/>
                                    <path d="M10.5 14.5a2 2 0 0 0 3-1.5"/>
                                    <path d="M8 6h.01M11 6h.01"/>
                                </svg>
                            </div>
                            <h2 class="th-brand">FAST WASH</h2>
                            <div class="th-status-pill">LABEL KERANJANG</div>
                            <p class="th-kode-lg"><?php echo e((string) $d['kode_pesanan']); ?></p>
                        </div>

                        <hr class="th-dash">

                        <div class="th-kv"><span class="k">Nama</span><span class="v bold"><?php echo e((string) $d['nama_pelanggan']); ?></span></div>
                        <div class="th-kv"><span class="k">Layanan</span><span class="v"><?php echo e((string) ($d['nama_layanan'] ?: '-')); ?></span></div>
                        <div class="th-kv"><span class="k">Berat/Qty</span><span class="v bold"><?php echo e($qtyFormat); ?> kg</span></div>

                        <hr class="th-solid">

                        <div class="th-center" style="margin: 6px 0;">
                            <div class="th-status-pill" style="margin: 0;"><?php echo e($statusBayarLabel); ?></div>
                        </div>

                        <hr class="th-solid">

                        <div class="th-kv"><span class="k">Catatan</span><span class="v"><?php echo e($catatanLabel !== '' ? $catatanLabel : '-'); ?></span></div>

                        <hr class="th-dash">

                        <div class="th-kv"><span class="k">Tanggal &amp; Jam</span><span class="v"><?php echo e($tanggalCetak); ?> WIB</span></div>
                        <div class="th-kv"><span class="k">Kasir</span><span class="v bold"><?php echo e($namaKasir); ?></span></div>
                    </article>
                <?php endforeach; ?>
            </section>
        </div>

        <div class="th-dialog-foot no-print">
            <div class="th-foot-actions">
                <button type="button" class="th-btn th-btn-sec" onclick="tutupModalLabelCucian()">Tutup</button>
                <button type="button" class="th-btn th-btn-pri" onclick="cetakLabelCucian()">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                    <span>Cetak Nota Cucian</span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Pratinjau & Area Cetak Nota Pelanggan (Thermal 80mm + QR Code) -->
<?php pesanan_render_modal_nota_pelanggan($notaData, true); ?>

<script>
    function bukaModalLabelCucian() {
        document.body.setAttribute('data-print-target', 'cucian');
        document.getElementById('modalLabelCucian').classList.add('show');
    }
    function tutupModalLabelCucian() {
        document.getElementById('modalLabelCucian').classList.remove('show');
        document.body.removeAttribute('data-print-target');
    }
    function cetakLabelCucian() {
        document.body.setAttribute('data-print-target', 'cucian');
        if (typeof window.fastwashSyncThermalPageSize === 'function') {
            window.fastwashSyncThermalPageSize('cucian');
        }
        window.print();
    }

    function bukaModalThermal() {
        document.body.setAttribute('data-print-target', 'pelanggan');
        document.getElementById('modalThermal').classList.add('show');
    }
    function tutupModalThermal() {
        document.getElementById('modalThermal').classList.remove('show');
        document.body.removeAttribute('data-print-target');
    }
    function cetakThermal() {
        document.body.setAttribute('data-print-target', 'pelanggan');
        if (typeof window.fastwashSyncThermalPageSize === 'function') {
            window.fastwashSyncThermalPageSize('pelanggan');
        }
        window.print();
    }

    async function salinLinkNotaQr() {
        const input  = document.getElementById('nota-qr-link');
        const defIco = document.getElementById('qrCopyDefault');
        const okIco  = document.getElementById('qrCopySuccess');
        if (!input) return;
        try {
            await navigator.clipboard.writeText(input.value);
        } catch (err) {
            input.select();
            document.execCommand('copy');
        }
        if (defIco && okIco) {
            defIco.classList.add('hidden');
            okIco.classList.remove('hidden');
            setTimeout(() => {
                okIco.classList.add('hidden');
                defIco.classList.remove('hidden');
            }, 1800);
        }
    }

    window.addEventListener('afterprint', function () {
        if (document.getElementById('modalThermal').classList.contains('show')) {
            document.body.setAttribute('data-print-target', 'pelanggan');
        } else if (document.getElementById('modalLabelCucian').classList.contains('show')) {
            document.body.setAttribute('data-print-target', 'cucian');
        } else {
            document.body.removeAttribute('data-print-target');
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            tutupModalLabelCucian();
            tutupModalThermal();
        }
    });

    document.addEventListener('DOMContentLoaded', function () {
        document.body.setAttribute('data-print-target', 'both');
        if (typeof window.fastwashSyncThermalPageSize === 'function') {
            window.fastwashSyncThermalPageSize('both');
        }
        window.setTimeout(function () {
            if (typeof window.fastwashSyncThermalPageSize === 'function') {
                window.fastwashSyncThermalPageSize('both');
            }
            window.print();
        }, 450);
    });
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
