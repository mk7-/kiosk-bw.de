<?php

declare(strict_types=1);

namespace Mk7\Mk7site\Middleware;

use Mk7\Mk7site\Service\AskService;
use Mk7\Mk7site\Service\Catalog;
use Mk7\Mk7site\Service\Feeds;
use Mk7\Mk7site\Service\MarkdownRenderer;
use Mk7\Mk7site\Service\NewsletterService;
use Mk7\Mk7site\Service\SearchIndex;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Routing\SiteRouteResult;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\PathUtility;

/**
 * Maschinenlesbare Oberfläche der Plattform — für LLMs, Agenten, Feedreader, Kalender:
 *
 *   /llms.txt  /llms-full.txt  /robots.txt  /opensearch.xml  /site.webmanifest
 *   /{seite}.md  /index.md  (oder Accept: text/markdown auf jeder Seite)
 *   /feed.xml  /termine.ics  /{termin}.ics
 *   /api/cases.json  /api/events.json  /api/index.json  /api/search?q=  /api/ask?q=  /api/openapi.json
 *   /api/newsletter/confirm?token=
 */
final class AgentEndpoints implements MiddlewareInterface
{
    public function __construct(
        private readonly Catalog $catalog,
        private readonly MarkdownRenderer $markdown,
        private readonly SearchIndex $index,
        private readonly AskService $ask,
        private readonly Feeds $feeds,
        private readonly NewsletterService $newsletter,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $site = $request->getAttribute('site');
        $routing = $request->getAttribute('routing');
        if (!$site instanceof Site || !$routing instanceof SiteRouteResult) {
            return $handler->handle($request);
        }
        $tail = '/' . ltrim($routing->getTail(), '/');
        $method = $request->getMethod();

        try {
            $response = match (true) {
                $tail === '/llms.txt' => $this->text($this->feeds->llms($site), 'text/plain'),
                $tail === '/llms-full.txt' => $this->text($this->feeds->llms($site, true), 'text/plain'),
                $tail === '/robots.txt' => $this->text($this->feeds->robots($site), 'text/plain'),
                $tail === '/opensearch.xml' => $this->text($this->feeds->openSearch($site), 'application/opensearchdescription+xml'),
                $tail === '/site.webmanifest' => $this->text($this->feeds->manifest($site, PathUtility::getPublicResourceWebPath('EXT:mk7site/Resources/Public/Icons/favicon.svg')), 'application/manifest+json'),
                $tail === '/feed.xml' => $this->text($this->feeds->atom($site), 'application/atom+xml'),
                $tail === '/termine.ics' => $this->text($this->feeds->ics($site, $this->catalog->events($site)), 'text/calendar', ['Content-Disposition' => 'inline; filename="kiosk-bw-termine.ics"']),
                $tail === '/api/cases.json' => $this->json(['cases' => array_map(Catalog::public(...), $this->catalog->cases($site))]),
                $tail === '/api/events.json' => $this->json([
                    'upcoming' => array_map(Catalog::public(...), $this->catalog->events($site, 'upcoming')),
                    'past' => array_map(Catalog::public(...), $this->catalog->events($site, 'past')),
                ]),
                $tail === '/api/index.json' => $this->json(['docs' => $this->index->documents($site)], 600),
                $tail === '/api/search' => $this->json(['query' => $this->q($request), 'results' => $this->index->search($site, $this->q($request), 12)], 60),
                $tail === '/api/ask' => $this->json($this->ask->ask($site, $this->q($request), $this->clientKey($request)), 0),
                $tail === '/api/openapi.json' => $this->json($this->openApi($site)),
                $tail === '/api/newsletter/confirm' => $this->confirm($site, $request),
                str_ends_with($tail, '.ics') => $this->eventIcs($site, $request, $routing, substr($tail, 0, -4)),
                str_ends_with($tail, '.md') => $this->markdownFor($site, $request, $routing, substr($tail, 0, -3)),
                $method === 'GET' && $this->prefersMarkdown($request) => $this->markdownFor($site, $request, $routing, $tail),
                default => null,
            };
        } catch (\Throwable $e) {
            $response = $this->json(['error' => 'internal', 'message' => 'Endpunkt nicht verfügbar.'], 0, 500);
        }

        return $response ?? $handler->handle($request);
    }

    private function markdownFor(Site $site, ServerRequestInterface $request, SiteRouteResult $routing, string $path): ?ResponseInterface
    {
        $uid = $path === '/index' || $path === '/' || $path === '' ? $site->getRootPageId() : $this->resolve($site, $request, $routing, $path);
        if ($uid === null) {
            return null;
        }
        $md = $this->markdown->page($site, $uid);
        if ($md === null) {
            return null;
        }
        return $this->text($md, 'text/markdown', [
            'Content-Disposition' => 'inline; filename="' . (trim(basename($path), '/') ?: 'index') . '.md"',
            'Vary' => 'Accept',
            'X-Robots-Tag' => 'noindex',
            'Link' => '<' . (string)$site->getRouter()->generateUri($uid) . '>; rel="canonical"',
        ]);
    }

    private function eventIcs(Site $site, ServerRequestInterface $request, SiteRouteResult $routing, string $path): ?ResponseInterface
    {
        $uid = $this->resolve($site, $request, $routing, $path);
        $event = $uid ? $this->catalog->byUid($site, $uid) : null;
        if ($event === null || $event['type'] !== 'event') {
            return null;
        }
        return $this->text($this->feeds->ics($site, [$event]), 'text/calendar', ['Content-Disposition' => 'attachment; filename="' . basename($path) . '.ics"']);
    }

    private function resolve(Site $site, ServerRequestInterface $request, SiteRouteResult $routing, string $path): ?int
    {
        $uri = $request->getUri()->withPath(rtrim((string)$site->getBase()->getPath(), '/') . $path);
        $route = new SiteRouteResult($uri, $site, $routing->getLanguage(), ltrim($path, '/'));
        try {
            $result = $site->getRouter()->matchRequest($request->withUri($uri), $route);
        } catch (\Throwable) {
            return null;
        }
        return $result instanceof PageArguments ? $result->getPageId() : null;
    }

    private function confirm(Site $site, ServerRequestInterface $request): ResponseInterface
    {
        $ok = $this->newsletter->confirm($site, (string)($request->getQueryParams()['token'] ?? ''));
        $target = (int)$site->getSettings()->get('kiosk.pages.newsletter', 0) ?: $site->getRootPageId();
        return new RedirectResponse((string)$site->getRouter()->generateUri($target, ['bestaetigt' => $ok ? '1' : '0']), 303);
    }

    private function prefersMarkdown(ServerRequestInterface $request): bool
    {
        $accept = strtolower($request->getHeaderLine('Accept'));
        return $accept !== '' && str_contains($accept, 'text/markdown') && (!str_contains($accept, 'text/html') || strpos($accept, 'text/markdown') < strpos($accept, 'text/html'));
    }

    private function q(ServerRequestInterface $request): string
    {
        $body = $request->getParsedBody();
        if (!is_array($body) && str_contains($request->getHeaderLine('Content-Type'), 'json')) {
            $body = json_decode((string)$request->getBody(), true);
        }
        return trim((string)($body['q'] ?? $request->getQueryParams()['q'] ?? ''));
    }

    private function clientKey(ServerRequestInterface $request): string
    {
        return (string)($request->getServerParams()['REMOTE_ADDR'] ?? 'anon');
    }

    private function text(string $body, string $type, array $headers = []): ResponseInterface
    {
        $response = new Response('php://temp', 200, $headers + [
            'Content-Type' => $type . '; charset=utf-8',
            'Cache-Control' => 'public, max-age=300',
            'Access-Control-Allow-Origin' => '*',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->getBody()->write($body);
        return $response;
    }

    private function json(array $data, int $maxAge = 300, int $status = 200): ResponseInterface
    {
        return new JsonResponse($data, $status, [
            'Cache-Control' => $maxAge > 0 ? 'public, max-age=' . $maxAge : 'no-store',
            'Access-Control-Allow-Origin' => '*',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    private function openApi(Site $site): array
    {
        $base = rtrim((string)$site->getBase(), '/');
        $get = static fn(string $summary, array $params = []): array => ['get' => ['summary' => $summary, 'parameters' => $params, 'responses' => ['200' => ['description' => 'OK']]]];
        $q = [['name' => 'q', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string']]];
        return [
            'openapi' => '3.1.0',
            'info' => ['title' => (string)$site->getSettings()->get('kiosk.brand.name', 'KI-OSK BW') . ' – Open Data API', 'version' => '1.0.0', 'description' => 'Lesender Zugriff auf Use Cases, Termine und Volltextsuche. Alle Seiten zusätzlich als Markdown: URL + .md'],
            'servers' => [['url' => $base]],
            'paths' => [
                '/api/cases.json' => $get('Alle Use Cases (Anwendungstyp, Teilmarkt, Region, Koordinaten, Markdown-URL)'),
                '/api/events.json' => $get('Kommende und vergangene Termine'),
                '/api/search' => $get('Volltextsuche', $q),
                '/api/ask' => $get('Frage in natürlicher Sprache, Antwort mit Quellen', $q),
                '/llms.txt' => $get('Übersicht für Sprachmodelle'),
                '/llms-full.txt' => $get('Alle Inhalte als Markdown'),
                '/termine.ics' => $get('Alle Termine als iCalendar'),
            ],
        ];
    }
}
