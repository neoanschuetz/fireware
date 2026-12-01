<?php
// QR-Code-Erzeugung ohne fremde Bibliothek, nach dem Verfahren von Project Nayuki (MIT-Lizenz):
// Byte-Modus, Fehlerkorrektur M (15 %), Version 1 bis 10 (bis 213 Zeichen, reicht für jede Adresse der App).
// qr_matrix() liefert die Module als Zeilen von true (dunkel) / false, qr_svg() ein SVG zum Einbetten.

function qr_matrix(string $text): array {
    $ecc = [0, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26];   // Fehlerkorrektur-Bytes je Block bei Stufe M
    $blocks = [0, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5];          // Anzahl Blöcke bei Stufe M
    $rawModules = function (int $v): int {
        $r = (16 * $v + 128) * $v + 64;
        if ($v >= 2) {
            $n = intdiv($v, 7) + 2;
            $r -= (25 * $n - 10) * $n - 55;
            if ($v >= 7) $r -= 36;
        }
        return $r;
    };
    $bytes = array_values(unpack('C*', $text) ?: []);
    for ($v = 1; ; $v++) {
        if ($v > 10) throw new InvalidArgumentException('Text zu lang für einen QR-Code');
        $capacity = (intdiv($rawModules($v), 8) - $ecc[$v] * $blocks[$v]) * 8;
        $countBits = $v < 10 ? 8 : 16;
        if (4 + $countBits + 8 * count($bytes) <= $capacity) break;
    }

    // Datenbits: Modus, Länge, Bytes, Abschluss, Füllbytes
    $bits = [];
    $push = function (int $val, int $len) use (&$bits) { for ($i = $len - 1; $i >= 0; $i--) $bits[] = ($val >> $i) & 1; };
    $push(4, 4);
    $push(count($bytes), $countBits);
    foreach ($bytes as $b) $push($b, 8);
    $push(0, min(4, $capacity - count($bits)));
    $push(0, (8 - count($bits) % 8) % 8);
    for ($pad = 0xEC; count($bits) < $capacity; $pad ^= 0xEC ^ 0x11) $push($pad, 8);
    $data = [];
    foreach (array_chunk($bits, 8) as $chunk) $data[] = (int) bindec(implode('', $chunk));

    // Reed-Solomon je Block, dann verschränkt
    $mul = function (int $x, int $y): int {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) { $z = (($z << 1) ^ (($z >> 7) * 0x11D)) & 0xFF; $z ^= (($y >> $i) & 1) * $x; }
        return $z;
    };
    $degree = $ecc[$v];
    $divisor = array_fill(0, $degree - 1, 0);
    $divisor[] = 1;
    for ($i = 0, $root = 1; $i < $degree; $i++) {
        for ($j = 0; $j < $degree; $j++) {
            $divisor[$j] = $mul($divisor[$j], $root);
            if ($j + 1 < $degree) $divisor[$j] ^= $divisor[$j + 1];
        }
        $root = $mul($root, 2);
    }
    $numBlocks = $blocks[$v];
    $rawCodewords = intdiv($rawModules($v), 8);
    $numShort = $numBlocks - $rawCodewords % $numBlocks;
    $shortLen = intdiv($rawCodewords, $numBlocks);
    $all = [];
    for ($i = 0, $k = 0; $i < $numBlocks; $i++) {
        $len = $shortLen - $degree + ($i < $numShort ? 0 : 1);
        $dat = array_slice($data, $k, $len);
        $k += $len;
        $rem = array_fill(0, $degree, 0);
        foreach ($dat as $b) {
            $factor = $b ^ array_shift($rem);
            $rem[] = 0;
            for ($j = 0; $j < $degree; $j++) $rem[$j] ^= $mul($divisor[$j], $factor);
        }
        if ($i < $numShort) $dat[] = 0;
        $all[] = array_merge($dat, $rem);
    }
    $codewords = [];
    for ($i = 0, $n = count($all[0]); $i < $n; $i++) {
        foreach ($all as $j => $block) if ($i !== $shortLen - $degree || $j >= $numShort) $codewords[] = $block[$i];
    }

    // Funktionsmuster: Suchmuster, Taktlinien, Ausrichtungsmuster, Versionsinformation
    $size = $v * 4 + 17;
    $m = array_fill(0, $size, array_fill(0, $size, false));
    $fn = $m;
    $set = function (int $x, int $y, bool $dark) use (&$m, &$fn) { $m[$y][$x] = $dark; $fn[$y][$x] = true; };
    for ($i = 0; $i < $size; $i++) { $set(6, $i, $i % 2 === 0); $set($i, 6, $i % 2 === 0); }
    foreach ([[3, 3], [$size - 4, 3], [3, $size - 4]] as [$cx, $cy]) {
        for ($dy = -4; $dy <= 4; $dy++) for ($dx = -4; $dx <= 4; $dx++) {
            $d = max(abs($dx), abs($dy));
            $x = $cx + $dx; $y = $cy + $dy;
            if ($x >= 0 && $x < $size && $y >= 0 && $y < $size) $set($x, $y, $d !== 2 && $d !== 4);
        }
    }
    $align = [];
    if ($v > 1) {
        $n = intdiv($v, 7) + 2;
        $step = (int) ceil(($v * 4 + 4) / ($n * 2 - 2)) * 2;
        $align = [6];
        for ($pos = $size - 7; count($align) < $n; $pos -= $step) array_splice($align, 1, 0, [$pos]);
    }
    $last = count($align) - 1;
    foreach ($align as $i => $ax) foreach ($align as $j => $ay) {
        if (($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0)) continue;
        for ($dy = -2; $dy <= 2; $dy++) for ($dx = -2; $dx <= 2; $dx++) $set($ax + $dx, $ay + $dy, max(abs($dx), abs($dy)) !== 1);
    }
    $format = function (int $mask) use ($set, $size) {
        $d = $mask; // Stufe M hat die Formatbits 00
        $rem = $d;
        for ($i = 0; $i < 10; $i++) $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        $bits = (($d << 10) | $rem) ^ 0x5412;
        $bit = fn($i) => (($bits >> $i) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) $set(8, $i, $bit($i));
        $set(8, 7, $bit(6)); $set(8, 8, $bit(7)); $set(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) $set(14 - $i, 8, $bit($i));
        for ($i = 0; $i < 8; $i++) $set($size - 1 - $i, 8, $bit($i));
        for ($i = 8; $i < 15; $i++) $set(8, $size - 15 + $i, $bit($i));
        $set(8, $size - 8, true);
    };
    $format(0);
    if ($v >= 7) {
        $rem = $v;
        for ($i = 0; $i < 12; $i++) $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
        $bits = ($v << 12) | $rem;
        for ($i = 0; $i < 18; $i++) {
            $dark = (($bits >> $i) & 1) === 1;
            $a = $size - 11 + $i % 3; $b = intdiv($i, 3);
            $set($a, $b, $dark); $set($b, $a, $dark);
        }
    }

    // Daten im Zickzack von rechts unten einsetzen
    $total = count($codewords) * 8;
    for ($i = 0, $right = $size - 1; $right >= 1; $right -= 2) {
        if ($right === 6) $right = 5;
        for ($vert = 0; $vert < $size; $vert++) for ($j = 0; $j < 2; $j++) {
            $x = $right - $j;
            $y = (($right + 1) & 2) === 0 ? $size - 1 - $vert : $vert;
            if (!$fn[$y][$x] && $i < $total) { $m[$y][$x] = (($codewords[$i >> 3] >> (7 - ($i & 7))) & 1) === 1; $i++; }
        }
    }

    // Die Maske mit der geringsten Strafpunktzahl wählen
    $masked = function (int $mask) use (&$m, &$fn, $size): array {
        $r = $m;
        for ($y = 0; $y < $size; $y++) for ($x = 0; $x < $size; $x++) {
            if ($fn[$y][$x]) continue;
            $inv = match ($mask) {
                0 => ($x + $y) % 2 === 0, 1 => $y % 2 === 0, 2 => $x % 3 === 0, 3 => ($x + $y) % 3 === 0,
                4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0, 5 => $x * $y % 2 + $x * $y % 3 === 0,
                6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0, 7 => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
            };
            if ($inv) $r[$y][$x] = !$r[$y][$x];
        }
        return $r;
    };
    $penalty = function (array $g) use ($size): int {
        $p = 0; $dark = 0;
        $lines = [];
        for ($i = 0; $i < $size; $i++) { $lines[] = $g[$i]; $lines[] = array_column($g, $i); }
        foreach ($lines as $line) {
            $run = 1;
            for ($i = 1; $i <= $size; $i++) {
                if ($i < $size && $line[$i] === $line[$i - 1]) { $run++; continue; }
                if ($run >= 5) $p += 3 + $run - 5;
                $run = 1;
            }
            $s = implode('', array_map('intval', $line));
            $p += 40 * (substr_count($s, '10111010000') + substr_count($s, '00001011101'));
        }
        for ($y = 0; $y < $size; $y++) for ($x = 0; $x < $size; $x++) {
            if ($g[$y][$x]) $dark++;
            if ($x < $size - 1 && $y < $size - 1 && $g[$y][$x] === $g[$y][$x + 1] && $g[$y][$x] === $g[$y + 1][$x] && $g[$y][$x] === $g[$y + 1][$x + 1]) $p += 3;
        }
        $total = $size * $size;
        return $p + 10 * max(0, (int) ceil(abs($dark * 20 - $total * 10) / $total) - 1);
    };
    $best = null;
    for ($mask = 0; $mask < 8; $mask++) {
        $format($mask);
        $score = $penalty($masked($mask));
        if ($best === null || $score < $best[1]) $best = [$mask, $score];
    }
    $format($best[0]);
    return $masked($best[0]);
}

// Als SVG mit 4 Modulen Ruhezone; die Größe bestimmt das umgebende CSS
function qr_svg(string $text, string $label = ''): string {
    $m = qr_matrix($text);
    $n = count($m) + 8;
    $d = '';
    foreach ($m as $y => $row) foreach ($row as $x => $dark) if ($dark) $d .= 'M' . ($x + 4) . ' ' . ($y + 4) . 'h1v1h-1z';
    return '<svg class="qr" viewBox="0 0 ' . $n . ' ' . $n . '" role="img" aria-label="' . htmlspecialchars($label ?: 'QR-Code') . '" shape-rendering="crispEdges">'
        . '<rect width="' . $n . '" height="' . $n . '" fill="#fff"/><path fill="#000" d="' . $d . '"/></svg>';
}
