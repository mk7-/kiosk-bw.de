<?php

declare(strict_types=1);

namespace Mk7\Mk7site\Mcp\Tool;

use Mcp\Capability\Attribute\McpTool;
use Mk7\Mk7site\Domain\Taxonomy;
use Mk7\Mk7site\Service\Catalog;
use NITSAN\NsT3AF\Mcp\Contract\McpToolHandlerInterface;
use TYPO3\CMS\Core\Site\SiteFinder;

final class ListCasesTool extends AbstractKioskTool implements McpToolHandlerInterface
{
    public function __construct(SiteFinder $siteFinder, private readonly Catalog $catalog)
    {
        parent::__construct($siteFinder);
    }

    /**
     * @param string $apptype Filter Anwendungstyp: generativ | workflow | werkzeuge | agentisch (leer = alle)
     * @param string $market Filter Teilmarkt, z. B. musik, film, design, kunst, xr (leer = alle)
     * @param string $region Filter Region (Regionalverband BW oder „extern“ = außerhalb BW), z. B. stuttgart, rhein-neckar (leer = alle)
     */
    #[McpTool(name: 'kiosk_list_cases', description: 'Listet die dokumentierten KI-Use-Cases der Kultur- und Kreativwirtschaft Baden-Württembergs, optional gefiltert nach Anwendungstyp, Teilmarkt und Region.')]
    public function execute(string $apptype = '', string $market = '', string $region = ''): string
    {
        $cases = array_filter($this->catalog->cases($this->site()), static fn(array $c): bool =>
            ($apptype === '' || $c['apptype'] === $apptype)
            && ($market === '' || $c['market'] === $market)
            && ($region === '' || $c['region'] === $region));
        return $this->out([
            'facets' => Taxonomy::facets(),
            'count' => count($cases),
            'cases' => array_values(array_map(Catalog::public(...), $cases)),
        ]);
    }
}
