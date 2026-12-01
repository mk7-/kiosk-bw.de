<?php

declare(strict_types=1);

namespace Mk7\Mk7site\Service;

use NITSAN\NsT3AF\Api\AiOptions;
use NITSAN\NsT3AF\Api\AiServiceInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * „Frag KI-OSK“ — Retrieval über den eigenen Index, Antwort über den in
 * AI Foundation (ns_t3af) konfigurierten Provider. Ohne Provider: extraktiv.
 * Es werden nur öffentliche Plattforminhalte als Kontext übergeben, nie Nutzerdaten.
 */
final class AskService
{
    public function __construct(
        private readonly SearchIndex $index,
        private readonly AiServiceInterface $ai,
        private readonly CacheManager $cacheManager,
        private readonly LoggerInterface $logger,
    ) {}

    /** @return array{mode: string, answer: string, sources: list<array<string, mixed>>, error?: string} */
    public function ask(Site $site, string $question, string $clientKey): array
    {
        $question = trim(mb_substr(strip_tags($question), 0, 500));
        $settings = $site->getSettings();
        $hits = $this->index->search($site, $question, 6);
        $sources = array_map(static fn(array $h, int $i): array => [
            'n' => $i + 1,
            'title' => $h['doc']['title'],
            'url' => $h['doc']['url'],
            'md' => $h['doc']['md'] ?? null,
            'type' => $h['doc']['t'],
            'snippet' => $h['snippet'],
        ], $hits, array_keys($hits));

        if ($question === '') {
            return ['mode' => 'empty', 'answer' => '', 'sources' => []];
        }
        if (!$settings->get('kiosk.ai.ask', true) || $hits === []) {
            return ['mode' => 'search', 'answer' => $hits === [] ? 'Dazu habe ich auf der Plattform nichts gefunden. Versuch es mit anderen Begriffen – oder reiche deinen eigenen Use Case ein.' : '', 'sources' => $sources];
        }
        if (!$this->allow($clientKey, (int)$settings->get('kiosk.ai.rateLimit', 20))) {
            return ['mode' => 'search', 'answer' => 'Für den Moment sind genug Fragen gestellt – hier die passendsten Treffer:', 'sources' => $sources, 'error' => 'rate-limit'];
        }

        $context = '';
        foreach ($hits as $i => $hit) {
            $doc = $hit['doc'];
            $context .= sprintf(
                "[%d] %s (%s) — %s\n%s\n\n",
                $i + 1,
                $doc['title'],
                $doc['url'],
                implode(' · ', array_filter([$doc['apptype'] ?? '', $doc['market'] ?? '', $doc['region'] ?? '', $doc['date'] ?? ''])),
                mb_substr($doc['text'] ?? $doc['sum'] ?? '', 0, 2200)
            );
        }
        $prompt = "QUELLEN:\n\n" . $context . "FRAGE: " . $question . "\n\nAntworte in maximal 6 Sätzen oder einer kurzen Liste. Verweise mit [n] auf Quellen.";

        try {
            $response = $this->ai->complete($prompt, new AiOptions(
                providerIdentifier: ((string)$settings->get('kiosk.ai.provider', '')) ?: null,
                temperature: 0.2,
                systemPrompt: (string)$settings->get('kiosk.ai.systemPrompt', ''),
                maxTokens: (int)$settings->get('kiosk.ai.maxTokens', 700),
                extensionKey: 'mk7site',
                featureKey: 'frontend.ask',
                featureLabel: 'Frag KI-OSK (Frontend-Suche)',
                requestSource: 'frontend',
            ));
            $answer = trim((string)$response->content);
            if ($answer !== '') {
                return ['mode' => 'ai', 'answer' => $answer, 'sources' => $sources];
            }
        } catch (\Throwable $e) {
            $this->logger->notice('Frag KI-OSK: kein Provider/Antwort – extraktiver Fallback', ['exception' => $e->getMessage()]);
        }

        return ['mode' => 'extract', 'answer' => $this->extract($hits), 'sources' => $sources];
    }

    private function extract(array $hits): string
    {
        $lines = [];
        foreach (array_slice($hits, 0, 3) as $i => $hit) {
            $lines[] = sprintf('**%s** [%d]: %s', $hit['doc']['title'], $i + 1, $hit['doc']['sum'] ?? $hit['snippet']);
        }
        return implode("\n\n", $lines);
    }

    private function allow(string $clientKey, int $perHour): bool
    {
        if ($perHour <= 0) {
            return true;
        }
        $cache = $this->cacheManager->getCache('mk7site_ratelimit');
        $id = 'ask_' . hash('sha256', $clientKey . date('YmdH'));
        $count = (int)$cache->get($id);
        if ($count >= $perHour) {
            return false;
        }
        $cache->set($id, $count + 1, [], 3700);
        return true;
    }
}
