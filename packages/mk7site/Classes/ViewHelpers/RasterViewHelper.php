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
        $svg = sprintf('<svg viewBox="0 0 %s %s" data-pitch="%s" %s focusable="false">', $raster['w'], $raster['h'], RasterDots::PITCH, $a11y);
        foreach ($raster['cols'] as $col) {
            $svg .= '<g data-x="' . $col['x'] . '">';
            foreach ($col['dots'] as [$x, $y, $d]) {
                $svg .= '<path style="--d:' . $d . '" d="M' . $x . ' ' . $y . 'h.01"/>';
            }
            $svg .= '</g>';
        }
        return $svg . '</svg>';
    }
}
