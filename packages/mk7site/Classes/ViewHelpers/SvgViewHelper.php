<?php

declare(strict_types=1);

namespace Mk7\Mk7site\ViewHelpers;

use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\Security\SvgSanitizer;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Gibt eine SVG-Datei (FAL) bereinigt inline aus — damit greifen currentColor,
 * Dark Mode und CSS-Animationen. Andere Dateitypen → leer.
 */
final class SvgViewHelper extends AbstractViewHelper
{
    protected $escapeOutput = false;

    public function __construct(private readonly SvgSanitizer $sanitizer) {}

    public function initializeArguments(): void
    {
        $this->registerArgument('file', 'mixed', 'FileReference / File', false, null);
        $this->registerArgument('code', 'string', 'SVG-Code (z. B. aus Site-Settings)', false, null);
        $this->registerArgument('class', 'string', 'CSS-Klasse für das <svg>', false, '');
        $this->registerArgument('label', 'string', 'aria-label (leer = dekorativ)', false, '');
    }

    public function render(): string
    {
        $svg = (string)($this->arguments['code'] ?? '');
        $file = $this->arguments['file'];
        if ($svg === '' && $file instanceof FileInterface && strtolower($file->getExtension()) === 'svg') {
            $svg = $file->getContents();
        }
        if (!str_contains($svg, '<svg')) {
            return '';
        }
        $svg = $this->sanitizer->sanitizeContent($svg);
        $svg = preg_replace('/<\?xml.*?\?>|<!DOCTYPE.*?>/s', '', $svg) ?? $svg;
        $label = (string)$this->arguments['label'];
        $attrs = ($this->arguments['class'] ? ' class="' . htmlspecialchars((string)$this->arguments['class']) . '"' : '')
            . ($label !== '' ? ' role="img" aria-label="' . htmlspecialchars($label) . '"' : ' aria-hidden="true" focusable="false"');
        return trim(preg_replace('/<svg\b/', '<svg' . $attrs, $svg, 1) ?? $svg);
    }
}
