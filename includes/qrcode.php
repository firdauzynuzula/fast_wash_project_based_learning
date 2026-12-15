<?php
/**
 * Fast Wash - Generator QR Code SVG (ISO/IEC 18004, Byte Mode, EC Level M, Versi 1–10)
 * Menghasilkan markup SVG presisi (shape-rendering="crispEdges") yang kompatibel
 * langsung dengan komponen QR Code Flowbite & cetak printer thermal tanpa dependensi eksternal.
 */

if (!function_exists('fastwash_qr_svg')) {
    /**
     * Tabel konfigurasi ISO/IEC 18004 untuk Error Correction Level M (Versi 1..10):
     * [totalCodewords, ecPerBlock, g1Blocks, g1Data, g2Blocks, g2Data, alignCoords]
     */
    function _fw_qr_version_spec(int $version): array
    {
        static $specs = [
            1  => [26,  10, 1, 16, 0, 0,  []],
            2  => [44,  16, 1, 28, 0, 0,  [6, 18]],
            3  => [70,  26, 1, 44, 0, 0,  [6, 22]],
            4  => [100, 18, 2, 32, 0, 0,  [6, 26]],
            5  => [134, 24, 2, 43, 0, 0,  [6, 30]],
            6  => [172, 16, 4, 27, 0, 0,  [6, 34]],
            7  => [196, 18, 4, 31, 0, 0,  [6, 22, 38]],
            8  => [242, 22, 2, 38, 2, 39, [6, 24, 42]],
            9  => [292, 22, 3, 36, 2, 37, [6, 26, 46]],
            10 => [346, 26, 4, 43, 1, 44, [6, 28, 50]],
        ];
        return $specs[$version];
    }

    /**
     * Perkalian di Galois Field GF(256) dengan polinomial primitif 0x11D.
     */
    function _fw_qr_gf_mul(int $a, int $b): int
    {
        $res = 0;
        for ($i = 0; $i < 8; $i++) {
            if (($b & 1) !== 0) {
                $res ^= $a;
            }
            $hi = $a & 0x80;
            $a = ($a << 1) & 0xFF;
            if ($hi !== 0) {
                $a ^= 0x1D;
            }
            $b >>= 1;
        }
        return $res;
    }

    /**
     * Menghitung polinomial generator Reed-Solomon derajat $degree.
     */
    function _fw_qr_rs_generator(int $degree): array
    {
        $poly = [1];
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            $next = array_fill(0, count($poly) + 1, 0);
            for ($j = 0; $j < count($poly); $j++) {
                $next[$j]     ^= $poly[$j];
                $next[$j + 1] ^= _fw_qr_gf_mul($poly[$j], $root);
            }
            $poly = $next;
            $root = _fw_qr_gf_mul($root, 2);
        }
        return $poly;
    }

    /**
     * Menghitung sisa pembagian polinomial Reed-Solomon (EC codewords).
     */
    function _fw_qr_rs_remainder(array $data, int $ecCount): array
    {
        $gen = _fw_qr_rs_generator($ecCount);
        $rem = array_fill(0, $ecCount, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($rem);
            $rem[] = 0;
            if ($factor !== 0) {
                for ($i = 0; $i < $ecCount; $i++) {
                    $rem[$i] ^= _fw_qr_gf_mul($gen[$i + 1], $factor);
                }
            }
        }
        return $rem;
    }

    /**
     * Menambahkan bit-bit bernilai $val sepanjang $len bit ke array bit.
     */
    function _fw_qr_push_bits(array &$bits, int $val, int $len): void
    {
        for ($i = $len - 1; $i >= 0; $i--) {
            $bits[] = ($val >> $i) & 1;
        }
    }

    /**
     * Membentuk matriks QR Code (boolean 2D) untuk teks Byte Mode dengan EC Level M.
     *
     * @return array<int, array<int, bool>>
     */
    function fastwash_qr_matrix(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $len   = count($bytes);

        // Pilih versi minimum 1..10 yang cukup menampung Byte Mode + header
        $version = 0;
        for ($v = 1; $v <= 10; $v++) {
            [, , $g1B, $g1D, $g2B, $g2D] = _fw_qr_version_spec($v);
            $dataCapBytes = $g1B * $g1D + $g2B * $g2D;
            $countBits    = ($v <= 9) ? 8 : 16;
            $neededBits   = 4 + $countBits + ($len * 8);
            if ($neededBits <= $dataCapBytes * 8) {
                $version = $v;
                break;
            }
        }
        if ($version === 0) {
            // Potong aman bila teks melampaui kapasitas versi 10 (213 byte)
            $version = 10;
            $bytes   = array_slice($bytes, 0, 213);
            $len     = count($bytes);
        }

        [, $ecPerBlock, $g1B, $g1D, $g2B, $g2D, $alignCoords] = _fw_qr_version_spec($version);
        $dataCapBytes = $g1B * $g1D + $g2B * $g2D;
        $dataCapBits  = $dataCapBytes * 8;

        // 1. Encode bitstream (Mode 0100 = Byte)
        $bits = [];
        _fw_qr_push_bits($bits, 0b0100, 4);
        _fw_qr_push_bits($bits, $len, ($version <= 9) ? 8 : 16);
        foreach ($bytes as $b) {
            _fw_qr_push_bits($bits, $b, 8);
        }

        // Terminator hingga 4 bit
        $termLen = min(4, $dataCapBits - count($bits));
        _fw_qr_push_bits($bits, 0, $termLen);

        // Padding agar kelipatan 8 bit
        while ((count($bits) % 8) !== 0) {
            $bits[] = 0;
        }

        // Pad codewords bergantian 0xEC dan 0x11
        $padIdx = 0;
        while (count($bits) < $dataCapBits) {
            _fw_qr_push_bits($bits, ($padIdx % 2 === 0) ? 0xEC : 0x11, 8);
            $padIdx++;
        }

        // Konversi bitstream ke data codewords
        $dataCodewords = [];
        for ($i = 0; $i < $dataCapBytes; $i++) {
            $cw = 0;
            for ($b = 0; $b < 8; $b++) {
                $cw = ($cw << 1) | $bits[$i * 8 + $b];
            }
            $dataCodewords[] = $cw;
        }

        // 2. Bagi blok & hitung Reed-Solomon EC codewords
        $dataBlocks = [];
        $ecBlocks   = [];
        $offset     = 0;
        for ($i = 0; $i < $g1B; $i++) {
            $blk          = array_slice($dataCodewords, $offset, $g1D);
            $dataBlocks[] = $blk;
            $ecBlocks[]   = _fw_qr_rs_remainder($blk, $ecPerBlock);
            $offset      += $g1D;
        }
        for ($i = 0; $i < $g2B; $i++) {
            $blk          = array_slice($dataCodewords, $offset, $g2D);
            $dataBlocks[] = $blk;
            $ecBlocks[]   = _fw_qr_rs_remainder($blk, $ecPerBlock);
            $offset      += $g2D;
        }

        // Interleave data codewords + EC codewords
        $allCodewords = [];
        $maxDataLen   = max($g1D, $g2D);
        for ($i = 0; $i < $maxDataLen; $i++) {
            foreach ($dataBlocks as $blk) {
                if (isset($blk[$i])) {
                    $allCodewords[] = $blk[$i];
                }
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            foreach ($ecBlocks as $ec) {
                $allCodewords[] = $ec[$i];
            }
        }

        // 3. Siapkan matriks modul & fungsi
        $size       = $version * 4 + 17;
        $modules    = array_fill(0, $size, array_fill(0, $size, false));
        $isFunction = array_fill(0, $size, array_fill(0, $size, false));

        $setFn = static function (int $x, int $y, bool $dark) use (&$modules, &$isFunction, $size): void {
            if ($x >= 0 && $x < $size && $y >= 0 && $y < $size) {
                $modules[$y][$x]    = $dark;
                $isFunction[$y][$x] = true;
            }
        };

        // Timing patterns (baris 6 & kolom 6)
        for ($i = 0; $i < $size; $i++) {
            $setFn(6, $i, ($i % 2) === 0);
            $setFn($i, 6, ($i % 2) === 0);
        }

        // Finder patterns + separator (3 sudut)
        $drawFinder = static function (int $cx, int $cy) use ($setFn): void {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $dist = max(abs($dx), abs($dy));
                    $dark = ($dist !== 2 && $dist !== 4);
                    $setFn($cx + $dx, $cy + $dy, $dark);
                }
            }
        };
        $drawFinder(3, 3);
        $drawFinder($size - 4, 3);
        $drawFinder(3, $size - 4);

        // Alignment patterns
        $nAlign = count($alignCoords);
        for ($i = 0; $i < $nAlign; $i++) {
            for ($j = 0; $j < $nAlign; $j++) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $nAlign - 1) || ($i === $nAlign - 1 && $j === 0)) {
                    continue;
                }
                $cx = $alignCoords[$i];
                $cy = $alignCoords[$j];
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $setFn($cx + $dx, $cy + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }

        // Cadangkan area format info (placeholder sebelum masking)
        for ($i = 0; $i <= 5; $i++) {
            $setFn(8, $i, false);
            $setFn($i, 8, false);
        }
        $setFn(8, 7, false);
        $setFn(8, 8, false);
        $setFn(7, 8, false);
        for ($i = 0; $i < 8; $i++) {
            $setFn($size - 1 - $i, 8, false);
        }
        for ($i = 0; $i < 7; $i++) {
            $setFn(8, $size - 1 - $i, false);
        }
        // Dark module tetap pada (8, 4*version + 9)
        $setFn(8, $size - 8, true);

        // Version info untuk versi >= 7 (18-bit BCH(18,6))
        if ($version >= 7) {
            $rem = $version;
            for ($i = 0; $i < 12; $i++) {
                $rem = ($rem << 1) ^ ((($rem >> 11) & 1) * 0x1F25);
            }
            $vBits = ($version << 12) | $rem;
            for ($i = 0; $i < 18; $i++) {
                $bit = (($vBits >> $i) & 1) !== 0;
                $a   = $size - 11 + ($i % 3);
                $b   = intdiv($i, 3);
                $setFn($a, $b, $bit);
                $setFn($b, $a, $bit);
            }
        }

        // 4. Tempatkan bit data secara zigzag dari kanan bawah ke kiri
        $bitIdx    = 0;
        $totalBits = count($allCodewords) * 8;
        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            $upward = ((($right + 1) & 2) === 0);
            for ($vert = 0; $vert < $size; $vert++) {
                $y = $upward ? ($size - 1 - $vert) : $vert;
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    if (!$isFunction[$y][$x]) {
                        $dark = false;
                        if ($bitIdx < $totalBits) {
                            $cw   = $allCodewords[$bitIdx >> 3];
                            $dark = (($cw >> (7 - ($bitIdx & 7))) & 1) !== 0;
                            $bitIdx++;
                        }
                        $modules[$y][$x] = $dark;
                    }
                }
            }
        }

        // Helper tulis format bits (EC Level M = 00, mask 0..7)
        $writeFormat = static function (array &$mat, int $mask) use ($size): void {
            $data = (0b00 << 3) | $mask; // EC Level M = 00
            $rem  = $data;
            for ($i = 0; $i < 10; $i++) {
                $rem = ($rem << 1) ^ ((($rem >> 9) & 1) * 0x537);
            }
            $fBits = (($data << 10) | $rem) ^ 0x5412;

            for ($i = 0; $i <= 5; $i++) {
                $mat[$i][8] = (($fBits >> $i) & 1) !== 0;
            }
            $mat[7][8] = (($fBits >> 6) & 1) !== 0;
            $mat[8][8] = (($fBits >> 7) & 1) !== 0;
            $mat[8][7] = (($fBits >> 8) & 1) !== 0;
            for ($i = 9; $i < 15; $i++) {
                $mat[8][14 - $i] = (($fBits >> $i) & 1) !== 0;
            }
            for ($i = 0; $i < 8; $i++) {
                $mat[8][$size - 1 - $i] = (($fBits >> $i) & 1) !== 0;
            }
            for ($i = 8; $i < 15; $i++) {
                $mat[$size - 15 + $i][8] = (($fBits >> $i) & 1) !== 0;
            }
            $mat[$size - 8][8] = true;
        };

        // 5. Evaluasi 8 mask pattern standar & pilih penalti terendah
        $bestMask    = 0;
        $bestPenalty = PHP_INT_MAX;
        $bestMat     = $modules;

        for ($mask = 0; $mask < 8; $mask++) {
            $cand = $modules;
            for ($y = 0; $y < $size; $y++) {
                for ($x = 0; $x < $size; $x++) {
                    if ($isFunction[$y][$x]) {
                        continue;
                    }
                    $invert = match ($mask) {
                        0 => (($x + $y) % 2) === 0,
                        1 => ($y % 2) === 0,
                        2 => ($x % 3) === 0,
                        3 => (($x + $y) % 3) === 0,
                        4 => ((intdiv($y, 2) + intdiv($x, 3)) % 2) === 0,
                        5 => (($x * $y) % 2 + ($x * $y) % 3) === 0,
                        6 => ((($x * $y) % 2 + ($x * $y) % 3) % 2) === 0,
                        7 => ((($x + $y) % 2 + ($x * $y) % 3) % 2) === 0,
                    };
                    if ($invert) {
                        $cand[$y][$x] = !$cand[$y][$x];
                    }
                }
            }
            $writeFormat($cand, $mask);

            // Hitung skor penalti (N1 run-length + N2 2x2 block + N4 rasio gelap)
            $penalty = 0;
            $darkCount = 0;
            for ($y = 0; $y < $size; $y++) {
                $runColor = $cand[$y][0];
                $runLen   = 1;
                if ($runColor) {
                    $darkCount++;
                }
                for ($x = 1; $x < $size; $x++) {
                    if ($cand[$y][$x]) {
                        $darkCount++;
                    }
                    if ($cand[$y][$x] === $runColor) {
                        $runLen++;
                        if ($runLen === 5) {
                            $penalty += 3;
                        } elseif ($runLen > 5) {
                            $penalty += 1;
                        }
                    } else {
                        $runColor = $cand[$y][$x];
                        $runLen   = 1;
                    }
                }
            }
            for ($x = 0; $x < $size; $x++) {
                $runColor = $cand[0][$x];
                $runLen   = 1;
                for ($y = 1; $y < $size; $y++) {
                    if ($cand[$y][$x] === $runColor) {
                        $runLen++;
                        if ($runLen === 5) {
                            $penalty += 3;
                        } elseif ($runLen > 5) {
                            $penalty += 1;
                        }
                    } else {
                        $runColor = $cand[$y][$x];
                        $runLen   = 1;
                    }
                }
            }
            for ($y = 0; $y < $size - 1; $y++) {
                for ($x = 0; $x < $size - 1; $x++) {
                    $c = $cand[$y][$x];
                    if ($c === $cand[$y][$x + 1] && $c === $cand[$y + 1][$x] && $c === $cand[$y + 1][$x + 1]) {
                        $penalty += 3;
                    }
                }
            }
            $k = intdiv(abs($darkCount * 20 - $size * $size * 10), $size * $size);
            $penalty += $k * 10;

            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $bestMask    = $mask;
                $bestMat     = $cand;
            }
        }

        return $bestMat;
    }

    /**
     * Merender QR Code menjadi SVG inline berformat Flowbite (crispEdges + stroke currentColor).
     */
    function fastwash_qr_svg(string $text, string $svgClass = 'w-full h-full text-gray-900', int $quietZone = 4): string
    {
        $mat   = fastwash_qr_matrix($text);
        $size  = count($mat);
        $total = $size + ($quietZone * 2);

        $paths = [];
        for ($y = 0; $y < $size; $y++) {
            $x = 0;
            while ($x < $size) {
                if (!$mat[$y][$x]) {
                    $x++;
                    continue;
                }
                $start = $x;
                while ($x < $size && $mat[$y][$x]) {
                    $x++;
                }
                $runLen  = $x - $start;
                $px      = $start + $quietZone;
                $py      = $y + $quietZone;
                $paths[] = "M{$px} {$py}.5h{$runLen}";
            }
        }

        $d = implode('', $paths);
        $cls = htmlspecialchars($svgClass, ENT_QUOTES, 'UTF-8');

        return '<svg class="' . $cls . '" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $total . ' ' . $total . '" shape-rendering="crispEdges" role="img" aria-label="QR Code Nota Pelanggan">'
            . '<path fill="#ffffff" d="M0 0h' . $total . 'v' . $total . 'H0z"></path>'
            . '<path stroke="currentColor" stroke-width="1" d="' . $d . '"></path>'
            . '</svg>';
    }
}
