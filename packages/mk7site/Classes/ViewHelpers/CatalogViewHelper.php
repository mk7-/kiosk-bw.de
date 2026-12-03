<?php

declare(strict_types=1);

namespace Mk7\Mk7site\ViewHelpers;

use Mk7\Mk7site\Service\Catalog;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Liefert normalisierte Use Cases / Termine / Seiten für Listen, Filter und Karte.
 *
 *   <f:variable name="cases" value="{mk7:catalog(type: 'case')}" />
 *   <f:variable name="events" value="{mk7:catalog(type: 'event', when: 'upcoming', limit: 6)}" />
 */
final class CatalogViewHelper extends AbstractViewHelper
{
    public function __construct(private readonly Catalog $catalog) {}

    public function initializeArguments(): void
    {
        $this->registerArgument('type', 'string', 'case | event | page | children', true);
        $this->registerArgument('when', 'string', 'Termine: upcoming | past | all', false, 'all');
        $this->registerArgument('limit', 'int', 'Maximale Anzahl (0 = alle)', false, 0);
        $this->registerArgument('parent', 'int', 'Für type=children: Elternseite', false, 0);
        $this->registerArgument('uid', 'int', 'Einzelner Eintrag', false, 0);
        $this->registerArgument('order', 'string', 'Reihenfolge: leer = Standard, random = zufällig (je Cache-Lauf)', false, '');
    }

    public function render(): mixed
    {
        $request = $this->renderingContext->hasAttribute(\Psr\Http\Message\ServerRequestInterface::class)
            ? $this->renderingContext->getAttribute(\Psr\Http\Message\ServerRequestInterface::class)
            : ($GLOBALS['TYPO3_REQUEST'] ?? null);
        $site = $request?->getAttribute('site');
        if (!$site instanceof Site) {
            return [];
        }
        if ((int)$this->arguments['uid'] > 0) {
            return $this->catalog->byUid($site, (int)$this->arguments['uid']);
        }
        $items = match ((string)$this->arguments['type']) {
            'case' => $this->catalog->cases($site),
            'event' => $this->catalog->events($site, (string)$this->arguments['when']),
            'children' => array_values(array_filter($this->catalog->all($site), fn(array $e): bool => $e['pid'] === (int)$this->arguments['parent'])),
            default => $this->catalog->pages($site),
        };
        if ($this->arguments['order'] === 'random') {
            shuffle($items);
        }
        $limit = (int)$this->arguments['limit'];
        return $limit > 0 ? array_slice($items, 0, $limit) : $items;
    }
}
