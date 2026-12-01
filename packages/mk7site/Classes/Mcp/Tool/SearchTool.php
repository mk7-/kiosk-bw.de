<?php

declare(strict_types=1);

namespace Mk7\Mk7site\Mcp\Tool;

use Mcp\Capability\Attribute\McpTool;
use Mk7\Mk7site\Service\SearchIndex;
use NITSAN\NsT3AF\Mcp\Contract\McpToolHandlerInterface;
use TYPO3\CMS\Core\Site\SiteFinder;

final class SearchTool extends AbstractKioskTool implements McpToolHandlerInterface
{
    public function __construct(SiteFinder $siteFinder, private readonly SearchIndex $index)
    {
        parent::__construct($siteFinder);
    }

    /**
     * @param string $query Suchbegriffe oder Frage, z. B. "Übertitel Theater"
     * @param int $limit Maximale Trefferzahl (1–20)
     */
    #[McpTool(name: 'kiosk_search', description: 'Volltextsuche über alle KI-OSK-BW-Inhalte (Use Cases, Termine, Seiten). Liefert Titel, URL, Markdown-URL und Textausschnitt.')]
    public function execute(string $query, int $limit = 8): string
    {
        $hits = $this->index->search($this->site(), $query, max(1, min(20, $limit)));
        return $this->out(['query' => $query, 'results' => array_map(static fn(array $h): array => [
            'title' => $h['doc']['title'], 'type' => $h['doc']['t'], 'url' => $h['doc']['url'], 'markdown' => $h['doc']['md'] ?? null, 'snippet' => $h['snippet'], 'score' => $h['score'],
        ], $hits)]);
    }
}
