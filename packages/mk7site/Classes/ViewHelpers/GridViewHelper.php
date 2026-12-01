<?php

declare(strict_types=1);

namespace Mk7\Mk7site\ViewHelpers;

use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Rechnet Spalten-Start/-Ende eines Content Blocks in das aktuelle Raster (12–24) um
 * und begrenzt ungültige Werte. Ausgabe: CSS-Custom-Properties für das style-Attribut.
 *
 *   style="{mk7:grid(start: data.mk7_col_start, end: data.mk7_col_end, cols: settings.cols)}"
 */
final class GridViewHelper extends AbstractViewHelper
{
    public function initializeArguments(): void
    {
        $this->registerArgument('start', 'mixed', 'Startspalte (0 = auto)', false, 0);
        $this->registerArgument('end', 'mixed', 'Endspalte inkl. (0 = auto)', false, 0);
        $this->registerArgument('cols', 'mixed', 'Spalten im Raster', false, 12);
    }

    public function render(): string
    {
        $cols = max(12, min(24, (int)$this->arguments['cols'] ?: 12));
        $start = (int)$this->arguments['start'];
        $end = (int)$this->arguments['end'];
        if ($start <= 0 && $end <= 0) {
            return '';
        }
        $start = $start > 0 ? min($start, $cols) : 1;
        $end = $end > 0 ? min(max($end, $start), $cols) : $cols;
        return sprintf('--cs:%d;--ce:%d;', $start, $end + 1);
    }
}
