<?php

declare(strict_types=1);

namespace Mk7\Mk7site\Service;

use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * „Frag KI-OSK“ — Frage in normaler Sprache, Antwort aus den eigenen Plattforminhalten:
 * die passendsten Use Cases/Termine mit Kernaussage und Quellenlinks.
 * Bewusst ohne KI-Modell (KIOS-2, Briefing: keine serverseitige LLM-Anbindung) – läuft
 * vollständig auf dem eigenen Server, ohne Drittanbieter und ohne laufende Kosten.
 */
final class AskService
{
    public function __construct(private readonly SearchIndex $index) {}

    /** @return array{mode: string, answer: string, sources: list<array<string, mixed>>} */
    public function ask(Site $site, string $question): array
    {
        $question = trim(mb_substr(strip_tags($question), 0, 500));
        if ($question === '' || !$site->getSettings()->get('kiosk.ai.ask', true)) {
            return ['mode' => 'empty', 'answer' => '', 'sources' => []];
        }
        $hits = $this->index->search($site, $question, 6);
        $sources = array_map(static fn(array $h, int $i): array => [
            'n' => $i + 1,
            'title' => $h['doc']['title'],
            'url' => $h['doc']['url'],
            'md' => $h['doc']['md'] ?? null,
            'type' => $h['doc']['t'],
            'snippet' => $h['snippet'],
        ], $hits, array_keys($hits));

        if ($hits === []) {
            return ['mode' => 'search', 'answer' => 'Dazu habe ich auf der Plattform nichts gefunden. Versuch es mit anderen Begriffen – oder reiche deinen eigenen Use Case ein.', 'sources' => []];
        }
        return ['mode' => 'extract', 'answer' => $this->extract($hits), 'sources' => $sources];
    }

    /** Kernaussagen der drei besten Treffer, mit Quellenverweis [n] */
    private function extract(array $hits): string
    {
        $lines = [];
        foreach (array_slice($hits, 0, 3) as $i => $hit) {
            $lines[] = sprintf('**%s** [%d]: %s', $hit['doc']['title'], $i + 1, $hit['doc']['sum'] ?? $hit['snippet']);
        }
        return implode("\n\n", $lines);
    }
}
