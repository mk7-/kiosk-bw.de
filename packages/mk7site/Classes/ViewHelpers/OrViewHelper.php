<?php

declare(strict_types=1);

namespace Mk7\Mk7site\ViewHelpers;

use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Wie f:or, aber auch leere Strings/Arrays gelten als „nicht gesetzt“ (Backend-Felder sind
 * selten null). "0" bleibt ein gültiger Wert.
 *   {data.mk7_link_label -> mk7:or(alternative: 'Mehr erfahren')}
 */
final class OrViewHelper extends AbstractViewHelper
{
    public function initializeArguments(): void
    {
        $this->registerArgument('alternative', 'mixed', 'Ersatzwert', false, null);
    }

    public function render(): mixed
    {
        $content = $this->renderChildren();
        return ($content === null || $content === '' || $content === []) ? $this->arguments['alternative'] : $content;
    }
}
