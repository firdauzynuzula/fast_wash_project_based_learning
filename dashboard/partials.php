<?php
/**
 * Fast Wash - Helper & Partials Dasbor
 * Fungsi utilitas untuk format angka rupiah ringkas, persentase perubahan KPI,
 * nama hari & bulan bahasa Indonesia, dan badge status Flowbite.
 */

/**
 * Format angka ke representasi rupiah ringkas (mis. Rp 1.2Jt, Rp 850Rb).
 */
function dashboard_format_rupiah_ringkas(float $angka): string
{
    $angka = max(0.0, $angka);
    if ($angka >= 1000000) {
        $val = round($angka / 1000000, 1);
        $str = str_replace('.0', '', (string) $val);
        return 'Rp ' . $str . 'Jt';
    }
    if ($angka >= 1000) {
        $val = round($angka / 1000, 1);
        $str = str_replace('.0', '', (string) $val);
        return 'Rp ' . $str . 'Rb';
    }
    return 'Rp ' . number_format($angka, 0, ',', '.');
}

/**
 * Hitung perubahan persentase hari ini dibandingkan kemarin.
 *
 * @return array{label: string, class: string, naik: bool|null}
 */
function dashboard_hitung_persen_perubahan(float $hariIni, float $kemarin): array
{
    if ($kemarin > 0) {
        $selisih = (($hariIni - $kemarin) / $kemarin) * 100;
        $round = (int) round($selisih);
        if ($round > 0) {
            return [
                'label' => '+' . $round . '% dari kemarin',
                'class' => 'text-emerald-500',
                'naik'  => true,
            ];
        }
        if ($round < 0) {
            return [
                'label' => $round . '% dari kemarin',
                'class' => 'text-rose-500',
                'naik'  => false,
            ];
        }
        return [
            'label' => '0% dari kemarin',
            'class' => 'text-slate-500',
            'naik'  => null,
        ];
    }

    if ($hariIni > 0) {
        return [
            'label' => '+100% dari kemarin',
            'class' => 'text-emerald-500',
            'naik'  => true,
        ];
    }

    return [
        'label' => 'Belum ada data kemarin',
        'class' => 'text-slate-400',
        'naik'  => null,
    ];
}

/**
 * Menghasilkan konfigurasi label & kelas CSS Flowbite badge status pesanan.
 *
 * @return array{label: string, class: string}
 */
function dashboard_badge_status(string $status): array
{
    return match (strtolower(trim($status))) {
        'diproses' => [
            'label' => 'di proses',
            'class' => 'bg-blue-50 text-blue-600 border border-blue-100',
        ],
        'selesai' => [
            'label' => 'selesai',
            'class' => 'bg-emerald-50 text-emerald-600 border border-emerald-100',
        ],
        'diterima' => [
            'label' => 'diterima',
            'class' => 'bg-slate-100 text-slate-600 border border-slate-200',
        ],
        'diambil' => [
            'label' => 'diambil',
            'class' => 'bg-green-50 text-blue-600 border border-blue-100',
        ],
        default => [
            'label' => strtolower($status),
            'class' => 'bg-slate-50 text-slate-600 border border-slate-200',
        ],
    };
}

/**
 * Konversi tanggal ke format singkat Indonesia (mis. "15 Sep").
 */
function dashboard_format_tanggal_singkat(?string $tgl): string
{
    if (empty($tgl)) {
        return '-';
    }
    $ts = strtotime($tgl);
    if (!$ts) {
        return '-';
    }
    $bulanMap = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];
    $b = (int) date('n', $ts);
    $d = date('j', $ts);
    return $d . ' ' . ($bulanMap[$b] ?? date('M', $ts));
}

/**
 * Konversi tanggal ke nama hari bahasa Indonesia (mis. "Senin").
 */
function dashboard_nama_hari_indonesia(string $tgl): string
{
    $hariMap = [
        'Sunday'    => 'Minggu',
        'Monday'    => 'Senin',
        'Tuesday'   => 'Selasa',
        'Wednesday' => 'Rabu',
        'Thursday'  => 'Kamis',
        'Friday'    => 'Jumat',
        'Saturday'  => 'Sabtu',
    ];
    $dayName = date('l', strtotime($tgl));
    return $hariMap[$dayName] ?? $dayName;
}
