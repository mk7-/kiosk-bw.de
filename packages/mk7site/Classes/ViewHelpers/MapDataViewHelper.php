<?php

declare(strict_types=1);

namespace Mk7\Mk7site\ViewHelpers;

use Mk7\Mk7site\Service\Catalog;
use Mk7\Mk7site\Service\MapGrid;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/** Marker-Daten (JSON, script-sicher) für die Raster-Karte: Use Cases und/oder Termine mit Rasterpunkt x/y */
final class MapDataViewHelper extends AbstractViewHelper
{
    protected $escapeOutput = false;

    public function __construct(private readonly Catalog $catalog) {}

    public function initializeArguments(): void
    {
        $this->registerArgument('cases', 'bool', 'Use Cases einbeziehen', false, true);
        $this->registerArgument('events', 'bool', 'Termine einbeziehen', false, true);
    }

    public function render(): string
    {
        $site = $this->renderingContext->getAttribute(ServerRequestInterface::class)->getAttribute('site');
        if (!$site instanceof Site) {
            return '[]';
        }
        $items = [];
        if ($this->arguments['cases']) {
            $items = array_merge($items, $this->catalog->cases($site));
        }
        if ($this->arguments['events']) {
            $items = array_merge($items, $this->catalog->events($site));
        }
        $now = time();
        $out = [];
        foreach ($items as $e) {
            $cell = MapGrid::cell($e['lat'], $e['lng'], $e['mapX'], $e['mapY']);
            if ($cell === null) {
                continue;
            }
            $out[] = array_filter([
                'id' => $e['uid'],
                't' => $e['type'],
                'title' => $e['title'],
                'url' => $e['path'],
                'x' => $cell[0],
                'y' => $cell[1],
                'sum' => mb_strimwidth($e['summary'], 0, 160, '…'),
                'apptype' => $e['apptype'],
                'apptypeLabel' => $e['apptypeLabel'],
                'market' => $e['market'],
                'region' => $e['region'],
                'place' => $e['place'] ?: $e['regionLabel'],
                'date' => $e['startTs'] ? date('d.m.Y', $e['startTs']) : null,
                'past' => $e['type'] === 'event' && $e['startTs'] && ($e['endTs'] ?: $e['startTs']) < $now,
            ], static fn(mixed $v): bool => $v !== null && $v !== '' && $v !== false);
        }
        return (string)json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    }
}
