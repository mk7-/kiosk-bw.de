<?php

declare(strict_types=1);

namespace Mk7\Mk7site\Mcp\Tool;

use Mcp\Capability\Attribute\McpTool;
use Mk7\Mk7site\Service\Catalog;
use Mk7\Mk7site\Service\MarkdownRenderer;
use NITSAN\NsT3AF\Mcp\Contract\McpToolHandlerInterface;
use TYPO3\CMS\Core\Site\SiteFinder;

final class GetPageTool extends AbstractKioskTool implements McpToolHandlerInterface
{
    public function __construct(SiteFinder $siteFinder, private readonly Catalog $catalog, private readonly MarkdownRenderer $markdown)
    {
        parent::__construct($siteFinder);
    }

    /**
     * @param string $ref Seiten-UID oder Pfad, z. B. "/use-cases/ki-uebertitel"
     */
    #[McpTool(name: 'kiosk_get_page', description: 'Liefert einen Use Case, Termin oder eine Seite von KI-OSK BW vollständig als Markdown (inkl. acht Abschnitten, Übertragbarkeit mit Anleitung, Prompt-Vorlage und Material).')]
    public function execute(string $ref): string
    {
        $site = $this->site();
        $entry = $this->catalog->bySlugOrUid($site, $ref);
        if ($entry === null) {
            return $this->out(['error' => 'not-found', 'ref' => $ref]);
        }
        return $this->out(['url' => $entry['url'], 'type' => $entry['type'], 'markdown' => $this->markdown->page($site, $entry['uid'])]);
    }
}
