<?php

declare(strict_types=1);

namespace Mk7\Mk7site\ViewHelpers;

use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/** mk7_text_media → text-media (Section-Klasse = Name des Content Blocks) */
final class ClassNameViewHelper extends AbstractViewHelper
{
    public function initializeArguments(): void
    {
        $this->registerArgument('value', 'string', 'CType', false, null);
    }

    public function render(): string
    {
        $value = (string)($this->arguments['value'] ?? $this->renderChildren());
        return str_replace('_', '-', preg_replace('/^mk7_/', '', $value) ?? $value);
    }
}
