<?php

declare(strict_types=1);

namespace Mk7\Mk7site\Mcp\Tool;

use Mcp\Capability\Attribute\McpTool;
use Mk7\Mk7site\Service\Catalog;
use NITSAN\NsT3AF\Mcp\Contract\McpToolHandlerInterface;
use TYPO3\CMS\Core\Site\SiteFinder;

final class ListEventsTool extends AbstractKioskTool implements McpToolHandlerInterface
{
    public function __construct(SiteFinder $siteFinder, private readonly Catalog $catalog)
    {
        parent::__construct($siteFinder);
    }

    /**
     * @param string $when upcoming | past | all
     */
    #[McpTool(name: 'kiosk_list_events', description: 'Listet Tour-Stationen und Transfer-Workshops von KI-OSK BW mit Datum, Ort, Koordinaten und Anmelde-URL.')]
    public function execute(string $when = 'upcoming'): string
    {
        $when = in_array($when, ['upcoming', 'past', 'all'], true) ? $when : 'upcoming';
        return $this->out(['when' => $when, 'events' => array_map(Catalog::public(...), $this->catalog->events($this->site(), $when))]);
    }
}
