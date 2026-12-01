<?php

declare(strict_types=1);

namespace Mk7\Mk7site\ViewHelpers;

use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Überschrift mit redaktionellen Umbrüchen: „KI um | die Ecke“ → KI um<br>die Ecke
 * und *Betonung* → <em>Betonung</em>. Sicher escaped.
 */
final class HeadlineViewHelper extends AbstractViewHelper
{
    protected $escapeOutput = false;

    public function initializeArguments(): void
    {
        $this->registerArgument('value', 'string', 'Text', false, null);
    }

    public function render(): string
    {
        $text = htmlspecialchars((string)($this->arguments['value'] ?? $this->renderChildren()), ENT_QUOTES | ENT_HTML5);
        $text = preg_replace('/\s*\|\s*/', '<br>', $text) ?? $text;
        return preg_replace('/\*([^*]+)\*/', '<em>$1</em>', $text) ?? $text;
    }
}
