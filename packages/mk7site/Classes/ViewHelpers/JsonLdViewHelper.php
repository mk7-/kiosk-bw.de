<?php

declare(strict_types=1);

namespace Mk7\Mk7site\ViewHelpers;

use Mk7\Mk7site\Domain\Taxonomy;
use Mk7\Mk7site\Service\Catalog;
use Mk7\Mk7site\Service\MarkdownRenderer;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Schema.org als JSON-LD-Graph — Organization, WebSite (+SearchAction), WebPage,
 * BreadcrumbList und je nach Seitentyp Event bzw. Article + HowTo (Adaption).
 *
 *   <mk7:jsonLd page="{data.uid}" breadcrumb="{breadcrumb}" />
 */
final class JsonLdViewHelper extends AbstractViewHelper
{
    protected $escapeOutput = false;

    public function __construct(
        private readonly Catalog $catalog,
        private readonly MarkdownRenderer $markdown,
    ) {}

    public function initializeArguments(): void
    {
        $this->registerArgument('page', 'int', 'Seiten-UID', true);
        $this->registerArgument('breadcrumb', 'array', 'Menü-Rootline', false, []);
    }

    public function render(): string
    {
        $request = $this->renderingContext->getAttribute(ServerRequestInterface::class);
        $site = $request->getAttribute('site');
        if (!$site instanceof Site) {
            return '';
        }
        $s = $site->getSettings();
        $base = rtrim((string)$site->getBase(), '/');
        $orgId = $base . '/#organization';
        $siteId = $base . '/#website';
        $entry = $this->catalog->byUid($site, (int)$this->arguments['page']);
        $pageRecord = $request->getAttribute('frontend.page.information')?->getPageRecord() ?? [];
        $url = $entry['url'] ?? (string)$request->getUri();

        $graph = [
            [
                '@type' => 'Organization',
                '@id' => $orgId,
                'name' => (string)$s->get('kiosk.brand.name'),
                'alternateName' => 'KI-OSK Baden-Württemberg',
                'slogan' => (string)$s->get('kiosk.brand.claim'),
                'description' => (string)$s->get('kiosk.brand.description'),
                'url' => $base . '/',
                'email' => (string)$s->get('kiosk.contact.email'),
                'areaServed' => ['@type' => 'State', 'name' => 'Baden-Württemberg'],
                'parentOrganization' => ['@type' => 'Organization', 'name' => (string)$s->get('kiosk.brand.organization')],
                'knowsAbout' => ['Künstliche Intelligenz', 'Kultur- und Kreativwirtschaft', ...array_values(Taxonomy::APPTYPE)],
                'sameAs' => array_values(array_filter(array_map('trim', preg_split('/\R/', (string)$s->get('kiosk.contact.social', '')) ?: []))),
            ],
            [
                '@type' => 'WebSite',
                '@id' => $siteId,
                'url' => $base . '/',
                'name' => (string)$s->get('kiosk.brand.name'),
                'inLanguage' => 'de-DE',
                'publisher' => ['@id' => $orgId],
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => ['@type' => 'EntryPoint', 'urlTemplate' => $base . '/?q={search_term_string}'],
                    'query-input' => 'required name=search_term_string',
                ],
            ],
            [
                '@type' => match ($entry['type'] ?? 'page') { 'case' => 'ItemPage', default => 'WebPage' },
                '@id' => $url . '#webpage',
                'url' => $url,
                'name' => (string)($pageRecord['seo_title'] ?? '') ?: (string)($pageRecord['title'] ?? ''),
                'description' => (string)($pageRecord['description'] ?? '') ?: (string)($entry['summary'] ?? ''),
                'isPartOf' => ['@id' => $siteId],
                'inLanguage' => 'de-DE',
                'dateModified' => date('c', (int)($pageRecord['SYS_LASTCHANGED'] ?? $pageRecord['tstamp'] ?? time())),
                'breadcrumb' => ['@id' => $url . '#breadcrumb'],
                'speakable' => ['@type' => 'SpeakableSpecification', 'cssSelector' => ['main h1', 'main .lead']],
                'encoding' => isset($entry['markdown']) ? ['@type' => 'MediaObject', 'encodingFormat' => 'text/markdown', 'contentUrl' => $entry['markdown']] : null,
            ],
        ];

        $items = [];
        foreach (array_values((array)$this->arguments['breadcrumb']) as $i => $crumb) {
            $items[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => (string)($crumb['title'] ?? ''), 'item' => $base . (string)($crumb['link'] ?? '')];
        }
        $graph[] = ['@type' => 'BreadcrumbList', '@id' => $url . '#breadcrumb', 'itemListElement' => $items];

        if (($entry['type'] ?? '') === 'event') {
            $graph[] = $this->event($entry, $orgId);
        }
        if (($entry['type'] ?? '') === 'case') {
            array_push($graph, ...$this->useCase($entry, $orgId, $url));
        }

        $json = json_encode(['@context' => 'https://schema.org', '@graph' => $this->clean($graph)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
        return '<script type="application/ld+json">' . $json . '</script>';
    }

    private function event(array $e, string $orgId): array
    {
        $deadlinePassed = $e['regDeadlineTs'] && $e['regDeadlineTs'] < time();
        return [
            '@type' => $e['eventType'] === 'workshop' ? ['Event', 'EducationEvent'] : 'Event',
            '@id' => $e['url'] . '#event',
            'name' => $e['title'],
            'description' => $e['summary'],
            'startDate' => $e['start'],
            'endDate' => $e['end'],
            'eventStatus' => 'https://schema.org/EventScheduled',
            'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
            'image' => $e['image'],
            'url' => $e['url'],
            'inLanguage' => 'de-DE',
            'isAccessibleForFree' => true,
            'location' => [
                '@type' => 'Place',
                'name' => $e['place'] ?: $e['regionLabel'],
                'address' => ['@type' => 'PostalAddress', 'streetAddress' => str_replace("\n", ', ', $e['address']), 'addressRegion' => 'Baden-Württemberg', 'addressCountry' => 'DE'],
                'geo' => $e['lat'] ? ['@type' => 'GeoCoordinates', 'latitude' => $e['lat'], 'longitude' => $e['lng']] : null,
            ],
            'organizer' => ['@id' => $orgId],
            'offers' => $e['registration'] ? [
                '@type' => 'Offer',
                'price' => '0',
                'priceCurrency' => 'EUR',
                'url' => $e['url'] . '#anmeldung',
                'availability' => $deadlinePassed ? 'https://schema.org/SoldOut' : 'https://schema.org/InStock',
                'validThrough' => $e['regDeadlineTs'] ? date('c', $e['regDeadlineTs']) : null,
            ] : null,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function useCase(array $e, string $orgId, string $url): array
    {
        $row = $e['row'];
        $license = Taxonomy::LICENSE[$e['license']][1] ?? null;
        $article = [
            '@type' => ['Article', 'LearningResource'],
            '@id' => $url . '#usecase',
            'headline' => $e['title'],
            'abstract' => $e['summary'],
            'description' => $e['summary'],
            'image' => $e['image'],
            'url' => $url,
            'mainEntityOfPage' => ['@id' => $url . '#webpage'],
            'inLanguage' => 'de-DE',
            'datePublished' => date('c', $e['created']),
            'dateModified' => date('c', $e['updated']),
            'publisher' => ['@id' => $orgId],
            'author' => match (true) {
                $e['maker'] !== '' => ['@type' => 'Person', 'name' => $e['maker'], 'affiliation' => $e['org'] ? ['@type' => 'Organization', 'name' => $e['org'], 'url' => $e['orgUrl'] ?: null] : null],
                $e['org'] !== '' => ['@type' => 'Organization', 'name' => $e['org'], 'url' => $e['orgUrl'] ?: null],
                default => ['@id' => $orgId],
            },
            'license' => $license ?: null,
            'isAccessibleForFree' => true,
            'learningResourceType' => 'Use Case',
            'genre' => $e['apptypeLabel'],
            'about' => array_values(array_filter([
                ['@type' => 'Thing', 'name' => 'Künstliche Intelligenz'],
                $e['apptypeLabel'] ? ['@type' => 'DefinedTerm', 'name' => $e['apptypeLabel'], 'inDefinedTermSet' => 'KI-OSK Anwendungstypen'] : null,
                $e['marketLabel'] ? ['@type' => 'DefinedTerm', 'name' => $e['marketLabel'], 'inDefinedTermSet' => 'KI-OSK Teilmärkte'] : null,
            ])),
            'keywords' => implode(', ', array_filter([$e['apptypeLabel'], $e['marketLabel'], $e['regionLabel'], ...$e['tools']])),
            'mentions' => array_map(static fn(string $t): array => ['@type' => 'SoftwareApplication', 'name' => $t], $e['tools']),
            'spatialCoverage' => $e['lat'] ? ['@type' => 'Place', 'name' => $e['place'] ?: $e['regionLabel'], 'geo' => ['@type' => 'GeoCoordinates', 'latitude' => $e['lat'], 'longitude' => $e['lng']]] : null,
            'encoding' => ['@type' => 'MediaObject', 'encodingFormat' => 'text/markdown', 'contentUrl' => $e['markdown']],
        ];
        $out = [$article];
        $adapt = trim((string)($row['mk7_adapt'] ?? ''));
        if ($adapt !== '') {
            preg_match_all('#<li[^>]*>(.*?)</li>#s', $adapt, $m);
            $steps = array_values(array_filter(array_map(static fn(string $s): string => trim(html_entity_decode(strip_tags($s))), $m[1] ?? [])));
            $out[] = [
                '@type' => 'HowTo',
                '@id' => $url . '#adaption',
                'name' => 'Adaption: ' . $e['title'],
                'description' => 'Schritt für Schritt auf das eigene Arbeitsumfeld übertragen.',
                'tool' => array_map(static fn(string $t): array => ['@type' => 'HowToTool', 'name' => $t], $e['tools']),
                'step' => $steps !== []
                    ? array_map(static fn(string $s, int $i): array => ['@type' => 'HowToStep', 'position' => $i + 1, 'text' => $s, 'url' => $url . '#adaption'], $steps, array_keys($steps))
                    : [['@type' => 'HowToStep', 'text' => trim(strip_tags($adapt))]],
                'supply' => trim((string)($row['mk7_prompt'] ?? '')) !== '' ? [['@type' => 'HowToSupply', 'name' => 'Prompt-Gerüst (siehe Seite)']] : null,
            ];
        }
        return $out;
    }

    private function clean(mixed $data): mixed
    {
        if (!is_array($data)) {
            return $data;
        }
        $out = [];
        foreach ($data as $k => $v) {
            $v = $this->clean($v);
            if ($v === null || $v === '' || $v === []) {
                continue;
            }
            $out[$k] = $v;
        }
        return array_is_list($data) ? array_values($out) : $out;
    }
}
