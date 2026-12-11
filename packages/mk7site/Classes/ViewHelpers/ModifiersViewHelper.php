<?php

declare(strict_types=1);

namespace Mk7\Mk7site\ViewHelpers;

use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Varianten-Felder eines Content Blocks → Klassen direkt an der <section>.
 * So braucht kein Block einen Wrapper: section.hero.cover.pos-bottom-left.height-tall
 */
final class ModifiersViewHelper extends AbstractViewHelper
{
    private const FIELDS = [
        'hero_mode' => '',
        'text_pos' => 'pos-',
        'height' => 'height-',
        'scrim' => 'scrim-',
        'visual_width' => 'visual-',
        'media_pos' => 'media-',
        'media_size' => 'size-',
        'valign' => 'valign-',
        'variant' => '',
        'text_cols' => 'textcols-',
        'card_cols' => 'cols-',
        'mk7_head_width' => 'hw-',
        'text_width' => 'tw-',
        'slider_mode' => 'mode-',
        'gallery' => 'gallery-',
        'view' => 'view-',
        'ground' => 'ground-',
        'exit' => 'exit-',
    ];

    public function initializeArguments(): void
    {
        $this->registerArgument('data', 'mixed', 'Record', true);
    }

    public function render(): string
    {
        $data = $this->arguments['data'];
        $classes = [];
        foreach (self::FIELDS as $field => $prefix) {
            $value = null;
            try {
                $value = is_object($data) && method_exists($data, 'has') ? ($data->has($field) ? $data->get($field) : null) : ($data[$field] ?? null);
            } catch (\Throwable) {
            }
            if (is_scalar($value) && (string)$value !== '' && preg_match('/^[a-z0-9-]+$/', (string)$value)) {
                $classes[] = $prefix . $value;
            }
        }
        return $classes === [] ? '' : ' ' . implode(' ', $classes);
    }
}
