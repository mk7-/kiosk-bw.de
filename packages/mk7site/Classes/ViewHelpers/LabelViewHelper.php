<?php

declare(strict_types=1);

namespace Mk7\Mk7site\ViewHelpers;

use Mk7\Mk7site\Domain\Taxonomy;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/** {mk7:label(group: 'apptype', value: data.mk7_apptype)} — oder {mk7:label(group: 'apptype')} für die ganze Liste */
final class LabelViewHelper extends AbstractViewHelper
{
    public function initializeArguments(): void
    {
        $this->registerArgument('group', 'string', 'apptype | market | region | status | eventType | license', true);
        $this->registerArgument('value', 'mixed', 'Wert', false, null);
    }

    public function render(): mixed
    {
        if ($this->arguments['value'] === null) {
            return Taxonomy::facets()[$this->arguments['group']] ?? [];
        }
        return Taxonomy::label((string)$this->arguments['group'], (string)$this->arguments['value']);
    }
}
