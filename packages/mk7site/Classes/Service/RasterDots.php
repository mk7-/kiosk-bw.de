<?php

declare(strict_types=1);

namespace Mk7\Mk7site\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Resource\FileInterface;

/**
 * Punktraster für den Content Block „Raster-Scrolly“ (KIOS-11).
 *
 * Quelle ist entweder ein Raster-SVG (Punkte als Pfade „Mx yh.01“ mit stroke-width oder als <circle>)
 * oder ein Foto: Es wird auf eine Zelle je Punkt verkleinert, Helligkeit und Deckkraft ergeben den
 * Durchmesser. Ergebnis sind nur Zahlen — das SVG baut der RasterViewHelper daraus neu auf.
 */
final class RasterDots
{
    /** Abstand der Rasterpunkte in SVG-Einheiten (wie im Prototyp von Christian) */
    public const PITCH = 5.5;
    /** größter Punkt im Verhältnis zum Rasterabstand */
    private const MAX = 0.82;
    /** kleinere Punkte entfallen */
    private const MIN = 0.5;
    /** höchstens so viele Punkte je Grafik — bei Fotos ohne Freisteller fallen die kleinsten weg */
    private const LIMIT = 6000;
    /** Raster-SVGs sind gestaltet, da bleibt bis hierhin jeder Punkt */
    private const LIMIT_SVG = 15000;

    public function __construct(
        #[Autowire(service: 'cache.mk7site')]
        private readonly FrontendInterface $cache,
    ) {}

    /**
     * @return array{w: float, h: float, cols: list<array{x: float, dots: list<array{0: float, 1: float, 2: float}>}>}|null
     */
    public function forFile(FileInterface $file, int $cols = 115): ?array
    {
        $cols = max(40, min(160, $cols));
        $svg = strtolower($file->getExtension()) === 'svg';
        $key = 'raster_' . sha1($file->getSha1() . '|' . ($svg ? 'svg' : $cols) . '|v4');
        $cached = $this->cache->get($key);
        if (is_array($cached)) {
            return $cached;
        }
        try {
            $raster = $svg ? $this->fromSvg($file->getContents()) : $this->fromBitmap($file->getForLocalProcessing(false), $cols);
        } catch (\Throwable) {
            $raster = null;
        }
        if ($raster !== null) {
            $this->cache->set($key, $raster, ['mk7site_raster']);
        }
        return $raster;
    }

    private function fromSvg(string $code): ?array
    {
        if (!preg_match('/<svg\b[^>]*\bviewBox\s*=\s*"\s*([\d.\-]+)[\s,]+([\d.\-]+)[\s,]+([\d.]+)[\s,]+([\d.]+)/i', $code, $vb)) {
            return null;
        }
        [, $minX, $minY, $w, $h] = array_map('floatval', $vb);
        $dots = [];
        preg_match_all('/<(path|circle|ellipse)\b([^>]*)>/i', $code, $elements, PREG_SET_ORDER);
        foreach ($elements as [, $tag, $attrs]) {
            preg_match_all('/\b([a-z\-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $attrs, $pairs);
            $a = array_change_key_case(array_combine($pairs[1], array_map(static fn($x, $y) => $x !== '' ? $x : $y, $pairs[2], $pairs[3])));
            $tag = strtolower($tag);
            if ($tag === 'circle') {
                $dots[] = [(float)($a['cx'] ?? 0) - $minX, (float)($a['cy'] ?? 0) - $minY, 2 * (float)($a['r'] ?? 0)];
            } elseif ($tag === 'ellipse') {
                $dots[] = [(float)($a['cx'] ?? 0) - $minX, (float)($a['cy'] ?? 0) - $minY, (float)($a['rx'] ?? 0) + (float)($a['ry'] ?? 0)];
            } elseif (isset($a['data-d']) || isset($a['stroke-width'])) {
                // Punkte als Pfade der Länge null mit rundem Ende, auch viele Teilpfade in einem Pfad („M… h.01 M… h.01“)
                foreach ($this->subpaths($a['d'] ?? '') as [$start]) {
                    $dots[] = [$start[0] - $minX, $start[1] - $minY, (float)($a['data-d'] ?? $a['stroke-width'])];
                }
            } else {
                // Gefüllte Kreise als Kontur (z. B. Illustrator-Export), auch zusammengesetzt: je Teilpfad Mitte und Durchmesser aus der Hülle
                foreach ($this->subpaths($a['d'] ?? '') as [, $box]) {
                    if ($box !== null) {
                        $dots[] = [($box[0] + $box[2]) / 2 - $minX, ($box[1] + $box[3]) / 2 - $minY, max($box[2] - $box[0], $box[3] - $box[1])];
                    }
                }
            }
        }
        $dots = array_values(array_filter($dots, static fn(array $d): bool => $d[2] > 0));
        // Auf den Rasterabstand des Skripts normieren, damit Fläche und Punkte übereinanderliegen
        $f = self::PITCH / ($this->pitchOf($dots) ?? self::PITCH);
        if (abs($f - 1) > 0.01) {
            $dots = array_map(static fn(array $d): array => [$d[0] * $f, $d[1] * $f, $d[2] * $f], $dots);
            [$w, $h] = [$w * $f, $h * $f];
        }
        return $this->group($dots, $w, $h, self::LIMIT_SVG);
    }

    /**
     * Teilpfade eines Pfads: je „M/m“ ein Eintrag mit Startpunkt und Hülle aus End- und Kontrollpunkten.
     * @return list<array{0: array{0: float, 1: float}, 1: array{0: float, 1: float, 2: float, 3: float}|null}>
     */
    private function subpaths(string $d): array
    {
        preg_match_all('/([MLHVCSQTAZ])([^MLHVCSQTAZ]*)/i', $d, $segments, PREG_SET_ORDER);
        $x = $y = $sx = $sy = 0.0;
        $parts = [];
        $xs = $ys = [];
        $close = static function () use (&$parts, &$xs, &$ys, &$sx, &$sy): void {
            if ($xs !== []) {
                $parts[] = [[$sx, $sy], count($xs) < 2 ? null : [min($xs), min($ys), max($xs), max($ys)]];
            }
            $xs = $ys = [];
        };
        foreach ($segments as [, $cmd, $args]) {
            preg_match_all('/-?(?:\d+\.?\d*|\.\d+)(?:e[-+]?\d+)?/i', $args, $n);
            $n = array_map('floatval', $n[0]);
            $rel = ctype_lower($cmd);
            switch (strtoupper($cmd)) {
                case 'Z':
                    [$x, $y] = [$sx, $sy];
                    break;
                case 'H':
                    foreach ($n as $v) { $x = $rel ? $x + $v : $v; $xs[] = $x; $ys[] = $y; }
                    break;
                case 'V':
                    foreach ($n as $v) { $y = $rel ? $y + $v : $v; $xs[] = $x; $ys[] = $y; }
                    break;
                case 'A':
                    // nur der Endpunkt (Argumente 6 und 7 je Bogen)
                    foreach (array_chunk($n, 7) as $c) {
                        if (count($c) === 7) { $x = $rel ? $x + $c[5] : $c[5]; $y = $rel ? $y + $c[6] : $c[6]; $xs[] = $x; $ys[] = $y; }
                    }
                    break;
                default:
                    // M, L, T: Punktpaare; C, S, Q: Kontroll- und Endpunkte relativ zum Segmentanfang
                    $size = ['M' => 2, 'L' => 2, 'T' => 2, 'C' => 6, 'S' => 4, 'Q' => 4][strtoupper($cmd)];
                    foreach (array_chunk($n, $size) as $i => $c) {
                        if (count($c) !== $size) { break; }
                        if (strtoupper($cmd) === 'M' && $i === 0) {
                            // neuer Teilpfad
                            $close();
                            [$x, $y] = $rel ? [$x + $c[0], $y + $c[1]] : [$c[0], $c[1]];
                            [$sx, $sy] = [$x, $y];
                            $xs[] = $x; $ys[] = $y;
                            continue;
                        }
                        [$bx, $by] = [$x, $y];
                        foreach (array_chunk($c, 2) as [$px, $py]) {
                            [$px, $py] = $rel ? [$bx + $px, $by + $py] : [$px, $py];
                            $xs[] = $px; $ys[] = $py;
                        }
                        [$x, $y] = [$px, $py];
                    }
            }
        }
        $close();
        return $parts;
    }

    /** Rasterabstand einer Punktwolke: häufigster Abstand benachbarter Spalten */
    private function pitchOf(array $dots): ?float
    {
        $xs = array_unique(array_map(static fn(array $d): string => (string)round($d[0], 1), $dots));
        sort($xs, SORT_NUMERIC);
        $gaps = [];
        for ($i = 1, $n = count($xs); $i < $n; $i++) {
            $g = round((float)$xs[$i] - (float)$xs[$i - 1], 1);
            if ($g > 0.5) { $gaps[(string)$g] = ($gaps[(string)$g] ?? 0) + 1; }
        }
        if ($gaps === []) {
            return null;
        }
        arsort($gaps);
        return (float)array_key_first($gaps);
    }

    private function fromBitmap(string $path, int $cols): ?array
    {
        $src = @imagecreatefromstring((string)file_get_contents($path));
        if ($src === false) {
            return null;
        }
        $rows = max(1, (int)round($cols * imagesy($src) / max(1, imagesx($src))));
        $img = imagecreatetruecolor($cols, $rows);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 255, 255, 255, 127));
        imagecopyresampled($img, $src, 0, 0, 0, 0, $cols, $rows, imagesx($src), imagesy($src));
        $dots = [];
        for ($y = 0; $y < $rows; $y++) {
            for ($x = 0; $x < $cols; $x++) {
                $c = imagecolorat($img, $x, $y);
                $alpha = 1 - (($c >> 24) & 0x7F) / 127;
                $lum = (0.2126 * (($c >> 16) & 0xFF) + 0.7152 * (($c >> 8) & 0xFF) + 0.0722 * ($c & 0xFF)) / 255;
                $d = (1 - $lum) * $alpha * self::PITCH * self::MAX;
                if ($d >= self::MIN) {
                    $dots[] = [($x + 0.5) * self::PITCH, ($y + 0.5) * self::PITCH, $d];
                }
            }
        }
        return $this->group($dots, $cols * self::PITCH, $rows * self::PITCH);
    }

    /** Punkte nach Spalten ordnen — die Maske läuft spaltenweise */
    private function group(array $dots, float $w, float $h, int $limit = self::LIMIT): ?array
    {
        if ($dots === [] || $w <= 0 || $h <= 0) {
            return null;
        }
        // Obergrenze fürs Markup: bei Fotos ohne Freisteller fallen die kleinsten Punkte weg
        if (count($dots) > $limit) {
            usort($dots, static fn(array $a, array $b): int => $b[2] <=> $a[2]);
            $dots = array_slice($dots, 0, $limit);
        }
        $cols = [];
        foreach ($dots as [$cx, $cy, $d]) {
            $cols[(string)round($cx, 2)][] = [round($cx, 2), round($cy, 2), round($d, 2)];
        }
        ksort($cols, SORT_NUMERIC);
        $out = [];
        foreach ($cols as $cx => $list) {
            $out[] = ['x' => round((float)$cx / $w, 3), 'dots' => $list];
        }
        return ['w' => round($w, 2), 'h' => round($h, 2), 'cols' => $out];
    }
}
