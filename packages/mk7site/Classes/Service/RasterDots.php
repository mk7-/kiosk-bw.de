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
    /** höchstens so viele Punkte je Grafik */
    private const LIMIT = 5000;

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
        $key = 'raster_' . sha1($file->getSha1() . '|' . ($svg ? 'svg' : $cols) . '|v2');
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
        preg_match_all('/<(path|circle)\b([^>]*)>/i', $code, $elements, PREG_SET_ORDER);
        foreach ($elements as [, $tag, $attrs]) {
            preg_match_all('/\b([a-z\-]+)\s*=\s*"([^"]*)"/i', $attrs, $pairs);
            $a = array_change_key_case(array_combine($pairs[1], $pairs[2]));
            if (strtolower($tag) === 'circle') {
                $dots[] = [(float)($a['cx'] ?? 0) - $minX, (float)($a['cy'] ?? 0) - $minY, 2 * (float)($a['r'] ?? 0)];
            } elseif (preg_match('/^\s*M\s*([\d.\-]+)[\s,]+([\d.\-]+)/i', $a['d'] ?? '', $m)) {
                $dots[] = [(float)$m[1] - $minX, (float)$m[2] - $minY, (float)($a['data-d'] ?? $a['stroke-width'] ?? 0)];
            }
        }
        return $this->group(array_filter($dots, static fn(array $d): bool => $d[2] > 0), $w, $h);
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
    private function group(array $dots, float $w, float $h): ?array
    {
        if ($dots === [] || $w <= 0 || $h <= 0) {
            return null;
        }
        // Obergrenze fürs Markup: bei Fotos ohne Freisteller fallen die kleinsten Punkte weg
        if (count($dots) > self::LIMIT) {
            usort($dots, static fn(array $a, array $b): int => $b[2] <=> $a[2]);
            $dots = array_slice($dots, 0, self::LIMIT);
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
