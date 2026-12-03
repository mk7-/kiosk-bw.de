<?php

declare(strict_types=1);

namespace Mk7\Mk7site\Service;

use Mk7\Mk7site\Domain\Taxonomy;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Core\Resource\FileRepository;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Extbase\Service\ImageService;

/**
 * Zentraler Lesezugriff auf Use Cases, Termine und Inhaltsseiten.
 * Eine Seite wird zum Use Case/Termin, sobald sie das Inhaltselement „Use Case“ bzw. „Termin“
 * enthält — die Seiteneigenschaften bleiben Navigation/SEO vorbehalten.
 * Genutzt von Fluid (ViewHelper), Middleware (JSON/Markdown/Feeds) und MCP-Tools.
 */
final class Catalog
{

    /** @var array<string, array<int, array<string, mixed>>> */
    private array $runtime = [];

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly FileRepository $fileRepository,
        private readonly ImageService $imageService,
    ) {}

    /** @return list<array<string, mixed>> */
    public function cases(Site $site): array
    {
        return array_values(array_filter($this->all($site), static fn(array $e): bool => $e['type'] === 'case'));
    }

    /**
     * @param 'upcoming'|'past'|'all' $when
     * @return list<array<string, mixed>>
     */
    public function events(Site $site, string $when = 'all'): array
    {
        $now = time();
        $events = array_filter($this->all($site), static fn(array $e): bool => $e['type'] === 'event');
        $events = array_filter($events, static fn(array $e): bool => match ($when) {
            // „Datum folgt“ (ohne Beginn) zählt als kommend
            'upcoming' => !$e['startTs'] || ($e['endTs'] ?: $e['startTs']) >= $now - 3600 * 6,
            'past' => $e['startTs'] && ($e['endTs'] ?: $e['startTs']) < $now - 3600 * 6,
            default => true,
        });
        usort($events, static fn(array $a, array $b): int => $when === 'past'
            ? $b['startTs'] <=> $a['startTs']
            : [!$a['startTs'], $a['startTs']] <=> [!$b['startTs'], $b['startTs']]);
        return array_values($events);
    }

    /** @return list<array<string, mixed>> */
    public function pages(Site $site): array
    {
        return array_values(array_filter($this->all($site), static fn(array $e): bool => $e['type'] === 'page'));
    }

    /** @return array<string, mixed>|null */
    public function byUid(Site $site, int $uid): ?array
    {
        return $this->all($site)[$uid] ?? null;
    }

    /** @return array<string, mixed>|null */
    public function bySlugOrUid(Site $site, string $ref): ?array
    {
        $ref = trim($ref);
        foreach ($this->all($site) as $entry) {
            if ((string)$entry['uid'] === $ref || $entry['path'] === $ref || trim($entry['path'], '/') === trim($ref, '/')) {
                return $entry;
            }
        }
        return null;
    }

    /**
     * Alle sichtbaren, indexierbaren Seiten der Site — normalisiert.
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(Site $site): array
    {
        $key = $site->getIdentifier();
        if (isset($this->runtime[$key])) {
            return $this->runtime[$key];
        }
        $qb = $this->connectionPool->getQueryBuilderForTable('pages');
        $qb->setRestrictions(new FrontendRestrictionContainer());
        $rows = $qb->select('*')
            ->from('pages')
            ->where(
                $qb->expr()->eq('doktype', 1),
                $qb->expr()->eq('sys_language_uid', 0),
                $qb->expr()->eq('no_index', 0),
            )
            ->orderBy('sorting')
            ->executeQuery()
            ->fetchAllAssociative();

        $tree = $this->treeUids($site->getRootPageId());
        $elements = $this->elements(array_keys($tree));
        $entries = [];
        foreach ($rows as $row) {
            if (!isset($tree[(int)$row['uid']])) {
                continue;
            }
            $entries[(int)$row['uid']] = $this->normalize($site, $row, $elements[(int)$row['uid']] ?? null);
        }
        return $this->runtime[$key] = $entries;
    }

    /** @return array<string, mixed> */
    /**
     * @param array<string, mixed> $page Seitendatensatz (URL, Navigation, SEO)
     * @param array<string, mixed>|null $ce Inhaltselement „Use Case“/„Termin“ (Daten)
     */
    public function normalize(Site $site, array $page, ?array $ce = null): array
    {
        $type = match ($ce['CType'] ?? '') {
            Taxonomy::CTYPE_CASE => 'case',
            Taxonomy::CTYPE_EVENT => 'event',
            default => 'page',
        };
        $row = $ce ?? [];
        $url = (string)$site->getRouter()->generateUri((int)$page['uid']);
        $path = parse_url($url, PHP_URL_PATH) ?: '/';
        $start = (int)($row['mk7_start'] ?? 0);
        $end = (int)($row['mk7_end'] ?? 0);
        $summary = trim((string)($row['mk7_summary'] ?? '')) ?: trim((string)($page['description'] ?? '')) ?: trim((string)($page['abstract'] ?? ''));

        return [
            'uid' => (int)$page['uid'],
            'pid' => (int)$page['pid'],
            'ce' => (int)($ce['uid'] ?? 0),
            'type' => $type,
            'title' => trim((string)($row['header'] ?? '')) ?: (string)$page['title'],
            'navTitle' => (string)($page['nav_title'] ?: $page['title']),
            'url' => $url,
            'path' => $path,
            'markdown' => rtrim($url, '/') . ((int)$page['uid'] === $site->getRootPageId() ? '/index.md' : '.md'),
            'summary' => $summary,
            'apptype' => (string)($row['mk7_apptype'] ?? ''),
            'apptypeLabel' => Taxonomy::label('apptype', $row['mk7_apptype'] ?? ''),
            'market' => (string)($row['mk7_market'] ?? ''),
            'marketLabel' => Taxonomy::label('market', $row['mk7_market'] ?? ''),
            'region' => (string)($row['mk7_region'] ?? ''),
            'regionLabel' => Taxonomy::label('region', $row['mk7_region'] ?? ''),
            'depth' => $type === 'case' ? ((string)($row['mk7_depth'] ?? '') ?: 'usecase') : '',
            'depthLabel' => $type === 'case' ? Taxonomy::label('depth', ((string)($row['mk7_depth'] ?? '') ?: 'usecase')) : '',
            'maker' => (string)($row['mk7_maker'] ?? ''),
            'org' => (string)($row['mk7_org'] ?? ''),
            'orgUrl' => (string)($row['mk7_org_url'] ?? ''),
            'takeaway' => (string)($row['mk7_takeaway'] ?? ''),
            'checkedTs' => (int)($row['mk7_checked'] ?? 0),
            'checked' => (int)($row['mk7_checked'] ?? 0) ? date('Y-m-d', (int)$row['mk7_checked']) : null,
            'onepager' => (string)($row['mk7_onepager'] ?? ''),
            'workshop' => (string)($row['mk7_workshop'] ?? ''),
            'tools' => array_values(array_filter(array_map('trim', explode(',', (string)($row['mk7_tools'] ?? ''))))),
            'place' => (string)($row['mk7_place'] ?? ''),
            'address' => (string)($row['mk7_address'] ?? ''),
            'lat' => self::coord($row['mk7_lat'] ?? null),
            'lng' => self::coord($row['mk7_lng'] ?? null),
            'mapX' => (int)($row['mk7_map_x'] ?? 0),
            'mapY' => (int)($row['mk7_map_y'] ?? 0),
            'eventType' => (string)($row['mk7_kind'] ?? ''),
            'eventTypeLabel' => Taxonomy::label('eventType', $row['mk7_kind'] ?? ''),
            'startTs' => $start,
            'endTs' => $end,
            'start' => $start ? date('c', $start) : null,
            'end' => $end ? date('c', $end) : null,
            'dateText' => trim((string)($row['mk7_date_text'] ?? '')),
            'tbd' => $type === 'event' && !$start,
            'registration' => (bool)($row['mk7_registration'] ?? false),
            'regUrl' => trim((string)($row['mk7_reg_url'] ?? '')),
            'regDeadlineTs' => (int)($row['mk7_reg_deadline'] ?? 0),
            'regNote' => (string)($row['mk7_reg_note'] ?? ''),
            'license' => (string)($row['mk7_license'] ?? ''),
            'raster' => $type === 'case' ? self::raster($row) : [],
            'image' => $ce !== null ? $this->imageUrl('tt_content', 'assets', (int)$ce['uid']) : $this->imageUrl('pages', 'media', (int)$page['uid']),
            'created' => (int)($ce['crdate'] ?? $page['crdate']),
            'updated' => (int)max((int)$page['tstamp'], (int)($page['SYS_LASTCHANGED'] ?? 0), (int)($ce['tstamp'] ?? 0)),
            'row' => $row,
            'page' => $page,
        ];
    }

    /** Öffentliche Felder (ohne Roh-Datensatz) — für JSON/MCP */
    public static function public(array $entry): array
    {
        unset($entry['row'], $entry['page'], $entry['pid'], $entry['ce'], $entry['startTs'], $entry['endTs'], $entry['regDeadlineTs'], $entry['checkedTs']);
        return array_filter($entry, static fn(mixed $v): bool => $v !== '' && $v !== null && $v !== []);
    }

    private static function coord(mixed $value): ?float
    {
        $value = (float)str_replace(',', '.', trim((string)$value));
        return $value !== 0.0 ? round($value, 6) : null;
    }

    /**
     * Erstes Inhaltselement „Use Case“/„Termin“ je Seite
     *
     * @param list<int> $pids
     * @return array<int, array<string, mixed>>
     */
    private function elements(array $pids): array
    {
        if ($pids === []) {
            return [];
        }
        $qb = $this->connectionPool->getQueryBuilderForTable('tt_content');
        $qb->setRestrictions(new FrontendRestrictionContainer());
        $rows = $qb->select('*')->from('tt_content')
            ->where(
                $qb->expr()->in('CType', $qb->createNamedParameter([Taxonomy::CTYPE_CASE, Taxonomy::CTYPE_EVENT], Connection::PARAM_STR_ARRAY)),
                $qb->expr()->in('pid', $qb->createNamedParameter($pids, Connection::PARAM_INT_ARRAY)),
                $qb->expr()->eq('sys_language_uid', 0),
            )
            ->orderBy('sorting')
            ->executeQuery()->fetchAllAssociative();
        $byPage = [];
        foreach ($rows as $row) {
            $byPage[(int)$row['pid']] ??= $row;
        }
        return $byPage;
    }

    /**
     * Acht feste Abschnitte (nur Tiefe „Use Case“) in Rasterreihenfolge — leere Abschnitte entfallen.
     *
     * @param array<string, mixed> $row Inhaltselement „Use Case“
     * @return list<array{field: string, no: int, title: string, text: string}>
     */
    public static function raster(array $row): array
    {
        if (($row['mk7_depth'] ?? '') === 'landkarte') {
            return [];
        }
        $out = [];
        $no = 0;
        foreach (Taxonomy::RASTER as $field => $title) {
            $no++;
            $text = trim((string)($row[$field] ?? ''));
            if ($text !== '' && $text !== '<p></p>') {
                $out[] = ['field' => $field, 'no' => $no, 'title' => $title, 'text' => $text];
            }
        }
        return $out;
    }

    private function imageUrl(string $table, string $field, int $uid): ?string
    {
        try {
            $refs = $this->fileRepository->findByRelation($table, $field, $uid);
            $ref = $refs[0] ?? null;
            if (!$ref instanceof FileReference) {
                return null;
            }
            if ($ref->getType() === 4) {
                // Video: Poster-Bild als Vorschau
                $poster = $this->fileRepository->findByRelation('sys_file_reference', 'tx_mk7site_poster', $ref->getUid());
                if (!($poster[0] ?? null) instanceof FileReference) {
                    return null;
                }
                $ref = $poster[0];
            }
            $image = $this->imageService->getImage('', $ref, true);
            $processed = $this->imageService->applyProcessingInstructions($image, [
                'width' => '1200c',
                'height' => '675c',
                'crop' => $ref->getProperty('crop') ? \TYPO3\CMS\Core\Imaging\ImageManipulation\CropVariantCollection::create((string)$ref->getProperty('crop'))->getCropArea('default')->makeAbsoluteBasedOnFile($image) : null,
            ]);
            return $this->imageService->getImageUri($processed, true);
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array<int, true> alle Seiten-UIDs unterhalb (inkl.) des Startpunkts */
    private function treeUids(int $root): array
    {
        $uids = [$root => true];
        $level = [$root];
        $qb = $this->connectionPool->getQueryBuilderForTable('pages');
        $qb->setRestrictions(new FrontendRestrictionContainer());
        for ($depth = 0; $depth < 12 && $level !== []; $depth++) {
            $q = clone $qb;
            $children = $q->select('uid')->from('pages')
                ->where($q->expr()->in('pid', $q->createNamedParameter($level, Connection::PARAM_INT_ARRAY)), $q->expr()->eq('sys_language_uid', 0))
                ->executeQuery()->fetchFirstColumn();
            $level = [];
            foreach ($children as $uid) {
                $uids[(int)$uid] = true;
                $level[] = (int)$uid;
            }
        }
        return $uids;
    }
}
