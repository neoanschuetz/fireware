<?php
// Schlichte PDF-Erzeugung ohne fremde Bibliothek: A4, Schriften Helvetica und Helvetica-Bold (in jedem PDF-Leser eingebaut),
// Text, Linien, Rechtecke, QR-Codes und JPEG-Bilder. Maße in Millimetern, Ursprung oben links.
require_once __DIR__ . '/qr.php';

final class Pdf {
    private array $pages = [];
    private string $page = '';
    private array $images = [];   // Pfad => [Name im PDF, Breite px, Höhe px, Farbraum]
    private const W = 210, H = 297;
    // Zeichenbreiten von Helvetica (1/1000 Schrifthöhe) für ASCII 32–126; Bold ist etwas breiter
    private const WIDTHS = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,
        278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,
        278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584];

    public function addPage(): void {
        if ($this->page !== '') $this->pages[] = $this->page;
        $this->page = ' ';
    }

    private static function pt(float $mm): string { return number_format($mm * 72 / 25.4, 2, '.', ''); }
    private static function enc(string $s): string {
        $s = mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
        return '(' . strtr($s, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']) . ')';
    }

    public function width(string $s, float $size, bool $bold = false): float {
        $w = 0;
        foreach (mb_str_split($s) as $ch) {
            $o = mb_ord($ch);
            $w += $o >= 32 && $o <= 126 ? self::WIDTHS[$o - 32] : (['Ä' => 667, 'Ö' => 778, 'Ü' => 722, 'ß' => 611, '·' => 278, '›' => 333][$ch] ?? 556);
        }
        return $w * ($bold ? 1.06 : 1) / 1000 * $size * 25.4 / 72;
    }

    // Eine Zeile Text; $y ist die Grundlinie. align: l, r oder c (bezogen auf $x)
    public function text(float $x, float $y, string $s, float $size = 10, bool $bold = false, string $align = 'l', float $gray = 0): void {
        if ($align !== 'l') $x -= $this->width($s, $size, $bold) / ($align === 'c' ? 2 : 1);
        $this->page .= sprintf("BT %.2F g /F%d %.1F Tf %s %s Td %s Tj ET\n", $gray, $bold ? 2 : 1, $size, self::pt($x), self::pt(self::H - $y), self::enc($s));
    }

    // Ein Absatz in Zeilen zerlegt, die in $width passen (für Texte, die über mehrere Seiten laufen können)
    public function lines(string $s, float $width, float $size, bool $bold = false): array {
        $out = [];
        $line = '';
        foreach (preg_split('/ +/', trim($s)) as $word) {
            $try = $line === '' ? $word : "$line $word";
            if ($line !== '' && $this->width($try, $size, $bold) > $width) { $out[] = $line; $line = $word; }
            else $line = $try;
        }
        $out[] = $line;
        return $out;
    }

    // Umbrochener Text in einer Spalte; gibt die Grundlinie unter der letzten Zeile zurück
    public function paragraph(float $x, float $y, float $width, string $s, float $size = 10, bool $bold = false, float $leading = 1.35): float {
        foreach (preg_split('/\R/', $s) as $para) {
            $line = '';
            foreach (preg_split('/ +/', $para) as $word) {
                $try = $line === '' ? $word : "$line $word";
                if ($line !== '' && $this->width($try, $size, $bold) > $width) {
                    $this->text($x, $y, $line, $size, $bold);
                    $y += $size * $leading * 25.4 / 72;
                    $line = $word;
                } else $line = $try;
            }
            $this->text($x, $y, $line, $size, $bold);
            $y += $size * $leading * 25.4 / 72;
        }
        return $y;
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $width = .3, float $gray = 0): void {
        $this->page .= sprintf("%.2F G %s w %s %s m %s %s l S\n", $gray, self::pt($width), self::pt($x1), self::pt(self::H - $y1), self::pt($x2), self::pt(self::H - $y2));
    }

    public function rect(float $x, float $y, float $w, float $h, ?float $fill = null, ?float $stroke = 0, float $width = .3): void {
        $op = $fill !== null && $stroke !== null ? 'B' : ($fill !== null ? 'f' : 'S');
        $this->page .= sprintf("%.2F g %.2F G %s w %s %s %s %s re %s\n", $fill ?? 0, $stroke ?? 0, self::pt($width), self::pt($x), self::pt(self::H - $y - $h), self::pt($w), self::pt($h), $op);
    }

    // Linienzug mit runden Enden (z. B. Striche einer Unterschrift); Punkte [[x, y], …] in mm
    public function polyline(array $points, float $width = .35): void {
        if (!$points) return;
        if (count($points) === 1) $points[] = [$points[0][0] + .05, $points[0][1]];
        $path = '';
        foreach ($points as $i => [$x, $y]) $path .= self::pt($x) . ' ' . self::pt(self::H - $y) . ($i ? ' l ' : ' m ');
        $this->page .= sprintf("0 G %s w 1 J 1 j %sS\n", self::pt($width), $path);
    }

    // QR-Code als Quadrat der Kantenlänge $size, ohne Ruhezone (die muss der Platz drumherum lassen)
    public function qr(float $x, float $y, float $size, string $text): void {
        $m = qr_matrix($text);
        $n = count($m);
        $s = $size / $n;
        $out = "0 g\n";
        foreach ($m as $r => $row) {
            // Benachbarte dunkle Module einer Zeile als ein Rechteck
            for ($c = 0; $c < $n; $c++) {
                if (!$row[$c]) continue;
                $start = $c;
                while ($c + 1 < $n && $row[$c + 1]) $c++;
                $out .= sprintf("%s %s %s %s re\n", self::pt($x + $start * $s), self::pt(self::H - $y - ($r + 1) * $s), self::pt(($c - $start + 1) * $s + .01), self::pt($s + .01));
            }
        }
        $this->page .= $out . "f\n";
    }

    // Logo der Kopfzeile (Schriftzug aus header.php) in Feuerrot; $y ist die Oberkante, Höhe = Breite × 100/425
    public function logo(float $x, float $y, float $width): void {
        static $path;
        $path ??= require __DIR__ . '/logo-pdf.php';
        $k = $width * 72 / 25.4 / 425;
        $this->page .= sprintf("q .655 .161 .125 rg %.5F 0 0 %.5F %s %s cm %s Q\n", $k, $k, self::pt($x), self::pt(self::H - $y), $path);
    }

    // Großer, schräger Schriftzug quer über die Seite (z. B. ENTWURF)
    // Ein JPEG-Bild, $w breit, oben links bei $x/$y; gibt die Höhe zurück (0, wenn es kein lesbares JPEG ist).
    // Das JPEG wird unverändert eingebettet (PDF kann es selbst entpacken), jedes Bild nur einmal, auch wenn es mehrfach vorkommt.
    public function image(float $x, float $y, float $w, string $path): float {
        $info = @getimagesize($path);
        if (!$info || $info[2] !== IMAGETYPE_JPEG) return 0;
        $this->images[$path] ??= ['Im' . (count($this->images) + 1), $info[0], $info[1], ['1' => '/DeviceGray', '4' => '/DeviceCMYK'][(string) ($info['channels'] ?? 3)] ?? '/DeviceRGB'];
        $h = $w * $info[1] / $info[0];
        $this->page .= sprintf("q %s 0 0 %s %s %s cm /%s Do Q\n", self::pt($w), self::pt($h), self::pt($x), self::pt(self::H - $y - $h), $this->images[$path][0]);
        return $h;
    }

    public function watermark(string $s): void {
        $size = 90;
        $w = $this->width($s, $size, true) * 72 / 25.4;
        $cx = self::W / 2 * 72 / 25.4; $cy = self::H / 2 * 72 / 25.4;
        $c = cos(M_PI / 4);
        $this->page .= sprintf("BT 0.88 g /F2 %d Tf %.4F %.4F %.4F %.4F %.2F %.2F Tm %s Tj ET\n", $size, $c, $c, -$c, $c, $cx - $w / 2 * $c + $size * .35 * $c, $cy - $w / 2 * $c - $size * .35 * $c, self::enc($s));
    }

    public function output(string $filename): void {
        if ($this->page !== '') $this->pages[] = $this->page;
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        ];
        $kids = [];
        $n = 5;
        $xobjects = '';
        foreach ($this->images as $path => [$name, $pw, $ph, $space]) {
            $data = (string) file_get_contents($path);
            // CMYK-JPEGs (aus Photoshop) sind invertiert gespeichert
            $objects[$n] = "<< /Type /XObject /Subtype /Image /Width $pw /Height $ph /ColorSpace $space /BitsPerComponent 8 /Filter /DCTDecode"
                . ($space === '/DeviceCMYK' ? ' /Decode [1 0 1 0 1 0 1 0]' : '') . ' /Length ' . strlen($data) . " >>\nstream\n$data\nendstream";
            $xobjects .= "/$name $n 0 R ";
            $n++;
        }
        $resources = '/Font << /F1 3 0 R /F2 4 0 R >>' . ($xobjects !== '' ? " /XObject << $xobjects>>" : '');
        foreach ($this->pages as $content) {
            $data = gzcompress($content);
            $objects[$n + 1] = '<< /Length ' . strlen($data) . " /Filter /FlateDecode >>\nstream\n" . $data . "\nendstream";
            $objects[$n] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << ' . $resources . ' >> /Contents ' . ($n + 1) . ' 0 R >>';
            $kids[] = "$n 0 R";
            $n += 2;
        }
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($objects);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n$body\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . ($n) . "\n0000000000 65535 f \n";
        for ($i = 1; $i < $n; $i++) $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        $pdf .= "trailer\n<< /Size $n /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
        fw_audit('export-pdf', fw_audit_page(), isset($_GET['id']) ? (int) $_GET['id'] : null);
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
    }
}
