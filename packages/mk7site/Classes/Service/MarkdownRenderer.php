<?php

declare(strict_types=1);

namespace Mk7\Mk7site\Service;

use League\HTMLToMarkdown\HtmlConverter;
use Mk7\Mk7site\Domain\Taxonomy;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Core\Domain\RecordFactory;
use TYPO3\CMS\Core\Domain\RecordInterface;
use TYPO3\CMS\Core\LinkHandling\TypolinkParameter;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Jede Seite als sauberes Markdown — für Menschen (Kopieren in das eigene KI-Modell),
 * für Agenten (Accept: text/markdown, *.md) und für llms-full.txt.
 */
final class MarkdownRenderer
{
    /** Felder, die nie im Markdown landen (Gestaltung, System) */
    private const SKIP = [
        'uid',
        'pid',
        'CType',
        'colPos',
        'sorting',
        'header_layout',
        'header_position',
        'header_link',
        'frame_class',
        'layout',
        'space_before_class',
        'space_after_class',
        'sectionIndex',
        'linkToTop',
        'date',
        'mk7_width',
        'mk7_layout',
        'mk7_col_start',
        'mk7_col_end',
        'mk7_pt',
        'mk7_pb',
        'mk7_minh',
        'mk7_theme',
        'mk7_parallax',
        'mk7_reveal',
        'mk7_hide',
        'header',
        'subheader',
        'mk7_label',
        'bodytext',
    ];

    private HtmlConverter $html;
    private ?Site $site = null;

    public function __construct(
        private readonly Catalog $catalog,
        private readonly ConnectionPool $connectionPool,
        private readonly RecordFactory $recordFactory,
    ) {
        $this->html = new HtmlConverter([
            'strip_tags' => true,
            'hard_break' => true,
            'header_style' => 'atx',
            'remove_nodes' => 'script style iframe',
            'list_item_style' => '-',
        ]);
    }

    public function page(Site $site, int $uid, bool $withFrontmatter = true): ?string
    {
        $entry = $this->catalog->byUid($site, $uid);
        if ($entry === null) {
            return null;
        }
        $this->site = $site;
        $brand = (string)$site->getSettings()->get('kiosk.brand.name', 'KI-osk BW');
        $out = [];
        if ($withFrontmatter) {
            $out[] = $this->frontmatter($entry, $brand);
        }
        $out[] = '# ' . $entry['title'];
        if ($entry['summary'] !== '') {
            $out[] = '> ' . str_replace("\n", "\n> ", $entry['summary']);
        }
        $out[] = match ($entry['type']) {
            'case' => $this->caseBody($entry),
            'event' => $this->eventBody($entry, $site),
            default => '',
        };
        $out[] = $this->contentElements($uid);
        if ($entry['type'] === 'case') {
            $out[] = $this->adaptBody($entry);
        }
        $out[] = sprintf("---\nQuelle: %s · %s%s", $brand, $entry['url'], $entry['type'] === 'case' && $entry['license'] ? ' · Lizenz: ' . Taxonomy::label('license', $entry['license']) : '');
        return $this->tidy(implode("\n\n", array_filter($out, static fn(string $s): bool => trim($s) !== ''))) . "\n";
    }

    private function frontmatter(array $e, string $brand): string
    {
        $fm = [
            'title' => $e['title'],
            'url' => $e['url'],
            'type' => match ($e['type']) {
                'case' => 'use-case',
                'event' => 'event',
                default => 'page'
            },
            'publisher' => $brand,
            'updated' => date('Y-m-d', $e['updated']),
        ];
        if ($e['type'] === 'case') {
            $fm += array_filter([
                'tiefe' => $e['depthLabel'],
                'anwendungstyp' => $e['apptypeLabel'],
                'teilmarkt' => $e['marketLabel'],
                'ort' => $e['place'],
                'region' => $e['regionLabel'],
                'macher' => $e['maker'],
                'organisation' => $e['org'],
                'link' => $e['orgUrl'],
                'werkzeuge' => $e['tools'] ? '[' . implode(', ', $e['tools']) . ']' : '',
                'stand' => $e['checked'],
                'lizenz' => Taxonomy::label('license', $e['license']),
            ]);
        }
        if ($e['type'] === 'event') {
            $fm += array_filter([
                'art' => $e['eventTypeLabel'],
                'beginn' => $e['start'],
                'ende' => $e['end'],
                'ort' => $e['place'],
                'region' => $e['regionLabel'],
            ]);
        }
        $lines = ['---'];
        foreach ($fm as $k => $v) {
            $v = (string)$v;
            $lines[] = $k . ': ' . (str_starts_with($v, '[') ? $v : '"' . addcslashes($v, '"\\') . '"');
        }
        $lines[] = '---';
        return implode("\n", $lines);
    }

    private function caseBody(array $e): string
    {
        $meta = array_filter([
            'Macher' => implode(', ', array_filter([$e['maker'], $e['org']])) . ($e['orgUrl'] ? ' (' . $e['orgUrl'] . ')' : ''),
            'Ort' => $e['place'],
            'Region' => $e['regionLabel'],
            'Teilmarkt' => $e['marketLabel'],
            'Anwendungstyp' => $e['apptypeLabel'],
            'Tiefe' => $e['depthLabel'],
            'Koordinaten' => $e['lat'] ? $e['lat'] . ', ' . $e['lng'] : '',
            'Stand' => $e['checkedTs'] ? date('d.m.Y', $e['checkedTs']) : '',
            'Lizenz' => Taxonomy::label('license', $e['license']),
        ]);
        $out = ["| Merkmal | Wert |\n|---|---|"];
        foreach ($meta as $k => $v) {
            $out[0] .= "\n| {$k} | " . str_replace('|', '\|', $v) . ' |';
        }
        if (trim(strip_tags($e['takeaway'])) !== '') {
            $out[] = "## Was andere daraus mitnehmen\n\n" . $this->md($e['takeaway']);
        }
        foreach ($e['raster'] as $block) {
            $title = $block['field'] === 'mk7_adapt' ? $block['title'] . ' – mit Anleitung' : $block['title'];
            $text = $this->md($block['text']);
            if ($block['field'] === 'mk7_models' && $e['tools'] !== []) {
                $text .= "\n\nWerkzeuge: " . implode(', ', $e['tools']);
            }
            $out[] = '## ' . $block['no'] . ' · ' . $title . "\n\n" . $text;
        }
        return implode("\n\n", $out);
    }

    /** Prompt-Vorlage (nur Tiefe „Use Case“) und Material-Links */
    private function adaptBody(array $e): string
    {
        $row = $e['row'];
        $out = [];
        if ($e['depth'] !== 'landkarte' && trim((string)($row['mk7_prompt'] ?? '')) !== '') {
            $out[] = "## Prompt-Vorlage\n\nPlatzhalter in [ECKIGEN KLAMMERN] durch das eigene Arbeitsumfeld ersetzen und in das eigene KI-Modell kopieren.\n\n```text\n" . trim((string)$row['mk7_prompt']) . "\n```";
        }
        $material = array_filter([
            'One-Pager' => $this->link($e['onepager']),
            'Werkstattformat' => $this->link($e['workshop']),
        ]);
        if ($material !== []) {
            $out[] = "## Material\n\n" . implode("\n", array_map(static fn(string $k, string $v): string => "- [{$k}]({$v})", array_keys($material), $material));
        }
        if ($e['depth'] === 'landkarte' && $e['orgUrl'] !== '') {
            $out[] = 'Zum Macher: ' . $this->link($e['orgUrl']);
        }
        return implode("\n\n", $out);
    }

    private function eventBody(array $e, Site $site): string
    {
        $fmt = new \IntlDateFormatter('de_DE', \IntlDateFormatter::FULL, \IntlDateFormatter::SHORT, 'Europe/Berlin');
        $rows = array_filter([
            'Art' => $e['eventTypeLabel'],
            'Beginn' => $e['startTs'] ? $fmt->format($e['startTs']) . ' Uhr' : ($e['dateText'] ?: 'Datum folgt'),
            'Ende' => $e['endTs'] ? $fmt->format($e['endTs']) . ' Uhr' : '',
            'Ort' => $e['place'],
            'Adresse' => str_replace("\n", ', ', $e['address']),
            'Region' => $e['regionLabel'],
            'Hinweis' => $e['regNote'],
            'Anmeldung' => $e['registration'] ? $e['url'] . '#anmeldung' : '',
            'Kalender (iCal)' => rtrim($e['url'], '/') . '.ics',
        ]);
        $out = "| | |\n|---|---|";
        foreach ($rows as $k => $v) {
            $out .= "\n| {$k} | {$v} |";
        }
        return $out;
    }

    /** Inhaltselemente (Content Blocks) generisch nach Markdown */
    public function contentElements(int $pageUid): string
    {
        $qb = $this->connectionPool->getQueryBuilderForTable('tt_content');
        $qb->setRestrictions(new FrontendRestrictionContainer());
        $rows = $qb->select('*')->from('tt_content')
            ->where($qb->expr()->eq('pid', $pageUid), $qb->expr()->eq('colPos', 0), $qb->expr()->eq('sys_language_uid', 0))
            ->orderBy('sorting')->executeQuery()->fetchAllAssociative();
        $blocks = [];
        foreach ($rows as $row) {
            if (in_array($row['CType'], [Taxonomy::CTYPE_CASE, Taxonomy::CTYPE_EVENT], true)) {
                continue; // Daten stehen bereits in Kopf/Raster/Adaption
            }
            if (str_starts_with((string)$row['CType'], 'mk7_case') || $row['CType'] === 'mk7_form') {
                // dynamische Listen/Karten/Formulare tragen keinen eigenen Text
                $block = $this->headerOf($row);
                if ($row['CType'] === 'mk7_form') {
                    $block .= ($block ? "\n\n" : '') . '_(Formular – nur im Browser ausfüllbar.)_';
                }
                $blocks[] = $block;
                continue;
            }
            try {
                $record = $this->recordFactory->createResolvedRecordFromDatabaseRow('tt_content', $row);
            } catch (\Throwable) {
                $record = null;
            }
            $parts = [$this->headerOf($row)];
            if (trim((string)($row['bodytext'] ?? '')) !== '') {
                $parts[] = $this->md((string)$row['bodytext']);
            }
            if ($record instanceof RecordInterface) {
                $parts[] = $this->walk($record->toArray(), 3);
            }
            $blocks[] = implode("\n\n", array_filter($parts));
        }
        return implode("\n\n", array_filter($blocks));
    }

    private function headerOf(array $row): string
    {
        $out = [];
        if (trim((string)($row['mk7_label'] ?? '')) !== '') {
            $out[] = '_— ' . trim((string)$row['mk7_label']) . '_';
        }
        if (trim((string)$row['header']) !== '' && (int)$row['header_layout'] !== 100) {
            $out[] = '## ' . trim((string)preg_replace('/\s*\|\s*/', ' ', (string)$row['header']));
        }
        if (trim((string)($row['subheader'] ?? '')) !== '') {
            $out[] = '**' . trim((string)$row['subheader']) . '**';
        }
        return implode("\n\n", $out);
    }

    private function walk(array $data, int $level): string
    {
        $out = [];
        // Buttons: Link + Beschriftung → [Beschriftung](URL)
        foreach (['mk7_link' => 'mk7_link_label', 'mk7_link2' => 'mk7_link2_label'] as $linkKey => $labelKey) {
            if (($data[$linkKey] ?? null) instanceof TypolinkParameter) {
                $url = $this->link($data[$linkKey]->url);
                if ($url !== '') {
                    $out[] = '[' . (trim((string)($data[$labelKey] ?? '')) ?: $url) . '](' . $url . ')';
                }
            }
            unset($data[$linkKey], $data[$labelKey]);
        }
        foreach ($data as $key => $value) {
            if (in_array($key, self::SKIP, true) || str_starts_with((string)$key, '_') || str_starts_with((string)$key, 'tab_') || str_starts_with((string)$key, 'palette_')) {
                continue;
            }
            $out[] = $this->value($value, $level, (string)$key);
        }
        return implode("\n\n", array_filter($out));
    }

    private function value(mixed $value, int $level, string $key): string
    {
        if ($value instanceof FileReference) {
            if (strtolower($value->getExtension()) === 'svg') {
                return ''; // dekorative Grafik
            }
            $alt = $value->getAlternative() ?: $value->getTitle() ?: $value->getName();
            $url = $this->absolute((string)$value->getPublicUrl());
            if ($value->getType() === 4 || in_array($value->getMimeType(), ['video/youtube', 'video/vimeo'], true)) {
                return '[Video: ' . $alt . '](' . $url . ')';
            }
            return $url ? '![' . $alt . '](' . $url . ')' . ($value->getDescription() ? "\n_" . $value->getDescription() . '_' : '') : '';
        }
        if ($value instanceof TypolinkParameter) {
            $url = $this->link($value->url);
            return $url !== '' ? '→ <' . $url . '>' : '';
        }
        if ($value instanceof RecordInterface) {
            $arr = $value->toArray();
            $head = '';
            foreach (['title', 'header', 'question', 'name', 'value'] as $titleKey) {
                if (is_string($arr[$titleKey] ?? null) && trim($arr[$titleKey]) !== '') {
                    $head = str_repeat('#', min($level, 6)) . ' ' . trim(strip_tags($arr[$titleKey]));
                    unset($arr[$titleKey]);
                    break;
                }
            }
            return trim($head . "\n\n" . $this->walk($arr, $level + 1));
        }
        if (is_iterable($value)) {
            $items = [];
            foreach ($value as $item) {
                $items[] = $this->value($item, $level, $key);
            }
            return implode("\n\n", array_filter($items));
        }
        if (is_string($value)) {
            $value = trim($value);
            // Select-Werte (klein, ohne Leerzeichen), Formate, Farben und Zahlen sind keine Inhalte
            if ($value === '' || preg_match('/^[a-z0-9_\-.#%\/]{1,40}$/', $value) || preg_match('/^[\d.,\/\s]+$/', $value) && mb_strlen($value) > 2) {
                return '';
            }
            if (str_starts_with($value, 't3://') || str_starts_with($value, 'http')) {
                $url = $this->link($value);
                return $url !== '' ? '→ <' . $url . '>' : '';
            }
            return str_contains($value, '<') ? $this->md($value) : $value;
        }
        return '';
    }

    private function link(string $link): string
    {
        $link = strtok(trim($link), ' ') ?: '';
        if (preg_match('#^t3://file\?uid=(\d+)#', $link, $m)) {
            try {
                return $this->absolute((string)\TYPO3\CMS\Core\Utility\GeneralUtility::makeInstance(\TYPO3\CMS\Core\Resource\ResourceFactory::class)->getFileObject((int)$m[1])->getPublicUrl());
            } catch (\Throwable) {
                return '';
            }
        }
        if (preg_match('#^t3://page\?uid=(\d+)#', $link, $m) && $this->site !== null) {
            try {
                return (string)$this->site->getRouter()->generateUri((int)$m[1]);
            } catch (\Throwable) {
                return '';
            }
        }
        if (str_starts_with($link, '/')) {
            return $this->absolute($link);
        }
        return preg_match('#^(https?:|mailto:)#', $link) ? $link : '';
    }

    private function absolute(string $url): string
    {
        if ($url === '' || preg_match('#^https?://#', $url) || $this->site === null) {
            return $url;
        }
        return rtrim((string)$this->site->getBase(), '/') . '/' . ltrim($url, '/');
    }

    public function md(string $html): string
    {
        try {
            return trim($this->html->convert($html));
        } catch (\Throwable) {
            return trim(strip_tags($html));
        }
    }

    private function tidy(string $md): string
    {
        $md = preg_replace("/\n{3,}/", "\n\n", $md) ?? $md;
        // relative Links/Bilder aus dem RTE absolut machen (Markdown wird außerhalb der Seite gelesen)
        $md = preg_replace_callback('/\]\((\/[^)\s]*)\)/', fn(array $m): string => '](' . $this->absolute($m[1]) . ')', $md) ?? $md;
        return trim($md);
    }
}
