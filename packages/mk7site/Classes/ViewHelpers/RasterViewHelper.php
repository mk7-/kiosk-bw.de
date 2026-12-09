<?php

declare(strict_types=1);

namespace Mk7\Mk7site\ViewHelpers;

use Mk7\Mk7site\Service\RasterDots;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Punktraster als Inline-SVG (Raster-Scrolly, KIOS-11). Je Spalte ein <g data-x>, je Punkt ein Pfad
 * der Länge null mit rundem Ende; der Durchmesser steht in --d, die Animation skaliert über --s (Spalte)
 * und --k (ganzes Bild). Ohne Skript stehen alle Punkte bei 100 %.
 */
final class RasterViewHelper extends AbstractViewHelper
{
    /** Punktgrößen in Stufen von 1/20 Rasterschritt */
    private const STEP = 0.05;

    protected $escapeOutput = false;

    public function __construct(private readonly RasterDots $dots) {}

    public function initializeArguments(): void
    {
        $this->registerArgument('file', 'mixed', 'FileReference / File (Foto oder Raster-SVG)', false, null);
        $this->registerArgument('cols', 'int', 'Spalten bei Fotos', false, 115);
        $this->registerArgument('label', 'string', 'Bildbeschreibung (leer = dekorativ)', false, '');
    }

    public function render(): string
    {
        $file = $this->arguments['file'];
        $raster = $file instanceof FileInterface ? $this->dots->forFile($file, (int)$this->arguments['cols'] ?: 115) : null;
        if ($raster === null) {
            return '';
        }
        $label = trim((string)$this->arguments['label']);
        $a11y = $label !== '' ? 'role="img" aria-label="' . htmlspecialchars($label) . '"' : 'aria-hidden="true"';
        // Kompakt: Koordinaten in Rasterschritten, Punktgrößen in Stufen, gleich große Punkte einer Spalte in einem Pfad
        $p = RasterDots::PITCH;
        $num = static fn(float $v): string => rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.');
        $svg = sprintf('<svg viewBox="0 0 %s %s" data-pitch="1" %s focusable="false">', $num($raster['w'] / $p), $num($raster['h'] / $p), $a11y);
        foreach ($raster['cols'] as $col) {
            $sizes = [];
            foreach ($col['dots'] as [$x, $y, $d]) {
                $step = (string)(round($d / $p / self::STEP) * self::STEP);
                $sizes[$step] = ($sizes[$step] ?? '') . 'M' . $num($x / $p) . ' ' . $num($y / $p) . 'h.01';
            }
            $svg .= '<g data-x="' . $col['x'] . '">';
            foreach ($sizes as $d => $path) {
                if ((float)$d > 0) {
                    $svg .= '<path style="--d:' . ltrim($d, '0') . '" d="' . $path . '"/>';
                }
            }
            $svg .= '</g>';
        }
        return $svg . '</svg>';
    }
}
