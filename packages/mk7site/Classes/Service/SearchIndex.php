<?php

declare(strict_types=1);

namespace Mk7\Mk7site\Service;

use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Kompakter Volltextindex (Seiten, Use Cases, Termine) — wird vom Browser einmalig
 * geladen (Command Palette ⌘K, Sprachsuche) und serverseitig für „Frag KI-OSK“ (ohne KI-Modell) genutzt.
 */
final class SearchIndex
{
    public function __construct(
        private readonly Catalog $catalog,
        private readonly MarkdownRenderer $markdown,
        #[Autowire(service: 'cache.mk7site')]
        private readonly FrontendInterface $cache,
    ) {}

    /** @return list<array<string, mixed>> */
    public function documents(Site $site): array
    {
        $key = 'index_' . $site->getIdentifier();
        $cached = $this->cache->get($key);
        if (is_array($cached)) {
            return $cached;
        }
        $docs = [];
        foreach ($this->catalog->all($site) as $entry) {
            $md = (string)$this->markdown->page($site, $entry['uid'], false);
            $text = $this->plain($md);
            $docs[] = array_filter([
                'id' => $entry['uid'],
                't' => $entry['type'],
                'title' => $entry['title'],
                'url' => $entry['path'],
                'md' => parse_url($entry['markdown'], PHP_URL_PATH),
                'sum' => $entry['summary'],
                'apptype' => $entry['apptypeLabel'],
                'market' => $entry['marketLabel'],
                'region' => $entry['regionLabel'],
                'place' => $entry['place'],
                'org' => $entry['org'],
                'tools' => implode(', ', $entry['tools']),
                'date' => $entry['start'],
                'text' => mb_substr($text, 0, 6000),
            ], static fn(mixed $v): bool => $v !== '' && $v !== null);
        }
        $this->cache->set($key, $docs, ['mk7site_index']);
        return $docs;
    }

    /**
     * BM25-artige Suche mit leichtem deutschem Stemming — schnell, ohne Fremddienst.
     *
     * @return list<array{doc: array<string, mixed>, score: float, snippet: string}>
     */
    public function search(Site $site, string $query, int $limit = 8): array
    {
        $terms = $this->terms($query);
        if ($terms === []) {
            return [];
        }
        $docs = $this->documents($site);
        $n = max(count($docs), 1);
        $df = [];
        $tokenized = [];
        foreach ($docs as $i => $doc) {
            $title = $this->terms($doc['title'] . ' ' . ($doc['sum'] ?? '') . ' ' . ($doc['apptype'] ?? '') . ' ' . ($doc['market'] ?? '') . ' ' . ($doc['region'] ?? '') . ' ' . ($doc['tools'] ?? '') . ' ' . ($doc['org'] ?? '') . ' ' . ($doc['place'] ?? ''));
            $body = $this->terms($doc['text'] ?? '');
            $tokenized[$i] = [$title, $body];
            foreach (array_unique(array_merge($title, $body)) as $t) {
                $df[$t] = ($df[$t] ?? 0) + 1;
            }
        }
        $avg = array_sum(array_map(static fn(array $t): int => count($t[1]), $tokenized)) / $n ?: 1;
        $results = [];
        foreach ($docs as $i => $doc) {
            [$title, $body] = $tokenized[$i];
            $tfTitle = array_count_values($title);
            $tfBody = array_count_values($body);
            $len = count($body) ?: 1;
            $score = 0.0;
            foreach ($terms as $t) {
                $matches = array_filter(array_keys($tfBody + $tfTitle), static fn(string $k): bool => $k === $t || (strlen($t) > 3 && str_starts_with($k, $t)));
                foreach ($matches as $m) {
                    $idf = log(1 + ($n - ($df[$m] ?? 0) + 0.5) / (($df[$m] ?? 0) + 0.5));
                    $tf = ($tfBody[$m] ?? 0);
                    $score += $idf * (($tf * 2.2) / ($tf + 1.2 * (0.25 + 0.75 * $len / $avg)));
                    $score += $idf * 2.5 * min($tfTitle[$m] ?? 0, 3);
                    if ($m !== $t) {
                        $score *= 0.92;
                    }
                }
            }
            if ($doc['t'] === 'case') {
                $score *= 1.15;
            }
            if ($score > 0) {
                $results[] = ['doc' => $doc, 'score' => round($score, 3), 'snippet' => $this->snippet($doc['text'] ?? ($doc['sum'] ?? ''), $terms)];
            }
        }
        usort($results, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);
        return array_slice($results, 0, $limit);
    }

    /** @return list<string> */
    public function terms(string $text): array
    {
        $text = mb_strtolower($text);
        $text = strtr($text, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        preg_match_all('/[a-z0-9]{2,}/', $text, $m);
        static $stop = ['und', 'oder', 'der', 'die', 'das', 'ein', 'eine', 'einen', 'mit', 'fuer', 'von', 'zu', 'im', 'in', 'ist', 'sind', 'auf', 'den', 'dem', 'des', 'wie', 'was', 'wer', 'gibt', 'es', 'ich', 'wir', 'sie', 'man', 'auch', 'als', 'bei', 'an', 'am', 'aus', 'nicht', 'kann', 'koennen', 'the', 'and', 'of', 'to', 'mir', 'mich', 'zeig', 'zeige', 'bitte'];
        $out = [];
        foreach ($m[0] as $w) {
            if (in_array($w, $stop, true)) {
                continue;
            }
            $out[] = $this->stem($w);
        }
        return $out;
    }

    private function stem(string $w): string
    {
        if (strlen($w) <= 4) {
            return $w;
        }
        foreach (['ungen', 'ung', 'heiten', 'heit', 'keiten', 'keit', 'ern', 'en', 'er', 'es', 'e', 's', 'n'] as $suffix) {
            if (str_ends_with($w, $suffix) && strlen($w) - strlen($suffix) >= 4) {
                return substr($w, 0, -strlen($suffix));
            }
        }
        return $w;
    }

    private function snippet(string $text, array $terms): string
    {
        $plain = preg_replace('/\s+/', ' ', $text) ?? $text;
        $lower = strtr(mb_strtolower($plain), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $pos = 0;
        foreach ($terms as $t) {
            $p = strpos($lower, $t);
            if ($p !== false) {
                $pos = $p;
                break;
            }
        }
        $start = max(0, $pos - 80);
        return ($start > 0 ? '…' : '') . trim(mb_substr($plain, $start, 240)) . '…';
    }

    public function plain(string $md): string
    {
        $md = preg_replace('/^---.*?---\s*/s', '', $md) ?? $md;
        $md = preg_replace('/!\[[^\]]*\]\([^)]*\)/', '', $md) ?? $md;
        $md = preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $md) ?? $md;
        $md = preg_replace('/[#>*_`|]+/', ' ', $md) ?? $md;
        return trim(preg_replace('/\s+/', ' ', $md) ?? $md);
    }
}
