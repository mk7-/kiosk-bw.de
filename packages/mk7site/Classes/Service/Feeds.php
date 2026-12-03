<?php

declare(strict_types=1);

namespace Mk7\Mk7site\Service;

use TYPO3\CMS\Core\Site\Entity\Site;

/** Atom-Feed, iCal (alle Termine / einzelner Termin), llms.txt, OpenSearch, Manifest, robots.txt */
final class Feeds
{
    public function __construct(
        private readonly Catalog $catalog,
        private readonly MarkdownRenderer $markdown,
    ) {}

    public function atom(Site $site): string
    {
        $brand = $this->s($site, 'kiosk.brand.name', 'KI-OSK BW');
        $base = rtrim((string)$site->getBase(), '/');
        $items = array_merge($this->catalog->cases($site), $this->catalog->events($site, 'upcoming'));
        usort($items, static fn(array $a, array $b): int => $b['updated'] <=> $a['updated']);
        $updated = $items[0]['updated'] ?? time();
        $x = static fn(string $s): string => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $out = '<?xml version="1.0" encoding="utf-8"?>' . "\n"
            . '<feed xmlns="http://www.w3.org/2005/Atom" xml:lang="de">'
            . '<title>' . $x($brand . ' · Use Cases & Termine') . '</title>'
            . '<subtitle>' . $x($this->s($site, 'kiosk.brand.tagline', '')) . '</subtitle>'
            . '<link rel="alternate" href="' . $x($base . '/') . '"/>'
            . '<link rel="self" href="' . $x($base . '/feed.xml') . '"/>'
            . '<id>' . $x($base . '/') . '</id>'
            . '<updated>' . date(DATE_ATOM, $updated) . '</updated>'
            . '<author><name>' . $x($this->s($site, 'kiosk.brand.organization', $brand)) . '</name></author>';
        foreach (array_slice($items, 0, 50) as $e) {
            $prefix = $e['type'] === 'event' ? '[' . $e['eventTypeLabel'] . ' · ' . ($e['startTs'] ? date('d.m.Y', $e['startTs']) : ($e['dateText'] ?: 'Datum folgt')) . '] ' : '[Use Case] ';
            $out .= '<entry>'
                . '<title>' . $x($prefix . $e['title']) . '</title>'
                . '<link rel="alternate" type="text/html" href="' . $x($e['url']) . '"/>'
                . '<link rel="alternate" type="text/markdown" href="' . $x($e['markdown']) . '"/>'
                . '<id>' . $x($e['url']) . '</id>'
                . '<published>' . date(DATE_ATOM, $e['created']) . '</published>'
                . '<updated>' . date(DATE_ATOM, $e['updated']) . '</updated>'
                . '<summary>' . $x($e['summary']) . '</summary>'
                . ($e['apptypeLabel'] ? '<category term="' . $x($e['apptype']) . '" label="' . $x($e['apptypeLabel']) . '"/>' : '')
                . ($e['marketLabel'] ? '<category term="' . $x($e['market']) . '" label="' . $x($e['marketLabel']) . '"/>' : '')
                . '</entry>';
        }
        return $out . '</feed>';
    }

    /** @param list<array<string, mixed>> $events */
    public function ics(Site $site, array $events): string
    {
        $brand = $this->s($site, 'kiosk.brand.name', 'KI-OSK BW');
        $host = $site->getBase()->getHost() ?: 'kiosk-bw.de';
        $esc = static fn(string $s): string => addcslashes(str_replace(["\r\n", "\n"], '\\n', $s), ',;\\');
        $utc = static fn(int $ts): string => gmdate('Ymd\THis\Z', $ts);
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//' . $brand . '//kiosk-bw.de//DE', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:' . $esc($brand . ' · Termine'), 'X-WR-TIMEZONE:Europe/Berlin'];
        foreach ($events as $e) {
            if (!$e['startTs']) {
                continue;
            }
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:event-' . $e['uid'] . '@' . $host;
            $lines[] = 'DTSTAMP:' . $utc($e['updated'] ?: time());
            $lines[] = 'DTSTART:' . $utc($e['startTs']);
            $lines[] = 'DTEND:' . $utc($e['endTs'] ?: $e['startTs'] + 7200);
            $lines[] = 'SUMMARY:' . $esc($e['eventTypeLabel'] . ': ' . $e['title']);
            $lines[] = 'DESCRIPTION:' . $esc($e['summary'] . "\n\n" . $e['url']);
            if ($e['place'] || $e['address']) {
                $lines[] = 'LOCATION:' . $esc(trim($e['place'] . ', ' . str_replace("\n", ', ', $e['address']), ', '));
            }
            if ($e['lat'] && $e['lng']) {
                $lines[] = 'GEO:' . $e['lat'] . ';' . $e['lng'];
            }
            $lines[] = 'URL:' . $e['url'];
            $lines[] = 'END:VEVENT';
        }
        $lines[] = 'END:VCALENDAR';
        // RFC 5545: Zeilen auf 75 Oktette falten
        $folded = array_map(static function (string $l): string {
            $out = '';
            while (strlen($l) > 74) {
                $cut = 74;
                while ($cut > 0 && (ord($l[$cut]) & 0xC0) === 0x80) {
                    $cut--;
                }
                $out .= substr($l, 0, $cut) . "\r\n ";
                $l = substr($l, $cut);
            }
            return $out . $l;
        }, $lines);
        return implode("\r\n", $folded) . "\r\n";
    }

    public function llms(Site $site, bool $full = false): string
    {
        $brand = $this->s($site, 'kiosk.brand.name', 'KI-OSK BW');
        $base = rtrim((string)$site->getBase(), '/');
        $out = '# ' . $brand . "\n\n> " . $this->s($site, 'kiosk.brand.description', '') . "\n\n";
        if ($full) {
            foreach ($this->catalog->all($site) as $e) {
                $out .= (string)$this->markdown->page($site, $e['uid']) . "\n\n";
            }
            return $out;
        }
        $out .= "Claim: " . $this->s($site, 'kiosk.brand.claim', '') . " · " . $this->s($site, 'kiosk.brand.tagline', '') . "\n\n"
            . "Alle Seiten sind als Markdown abrufbar: URL + `.md` (Startseite: `/index.md`) oder per `Accept: text/markdown`. "
            . "Die Use Cases stehen unter offener Lizenz (meist CC BY 4.0) und folgen einem festen Raster: Ausgangslage, Lösung, Ergebnis, Aufwand, Learnings, Recht/Ethik, Adaptionsleitfaden und Prompt-Gerüst.\n\n"
            . "## Maschinenlesbar\n\n"
            . "- [Alles in einer Datei](" . $base . "/llms-full.txt): sämtliche Seiten als Markdown\n"
            . "- [Use Cases (JSON)](" . $base . "/api/cases.json): strukturierte Liste mit Anwendungstyp, Teilmarkt, Region, Koordinaten\n"
            . "- [Termine (JSON)](" . $base . "/api/events.json) · [iCal](" . $base . "/termine.ics)\n"
            . "- [Suche (JSON)](" . $base . "/api/search?q=musik): Volltextsuche, `q` = Suchbegriff\n"
            . "- [Fragen (JSON)](" . $base . "/api/ask?q=Wie+nutzen+Theater+KI): Antwort mit Quellen\n"
            . "- [OpenAPI](" . $base . "/api/openapi.json) · [Atom-Feed](" . $base . "/feed.xml) · [Sitemap](" . $base . "/sitemap.xml)\n\n";
        $cases = $this->catalog->cases($site);
        if ($cases !== []) {
            $out .= "## Use Cases\n\n";
            foreach ($cases as $e) {
                $out .= '- [' . $e['title'] . '](' . $e['markdown'] . '): ' . trim($e['summary'] . ' (' . implode(' · ', array_filter([$e['apptypeLabel'], $e['marketLabel'], $e['regionLabel']])) . ')') . "\n";
            }
            $out .= "\n";
        }
        $events = $this->catalog->events($site, 'upcoming');
        if ($events !== []) {
            $out .= "## Termine\n\n";
            foreach ($events as $e) {
                $out .= '- [' . $e['title'] . '](' . $e['markdown'] . '): ' . $e['eventTypeLabel'] . ', ' . ($e['startTs'] ? date('d.m.Y H:i', $e['startTs']) : ($e['dateText'] ?: 'Datum folgt')) . ($e['place'] ? ', ' . $e['place'] : '') . "\n";
            }
            $out .= "\n";
        }
        $out .= "## Seiten\n\n";
        foreach ($this->catalog->pages($site) as $e) {
            $out .= '- [' . $e['title'] . '](' . $e['markdown'] . ')' . ($e['summary'] ? ': ' . $e['summary'] : '') . "\n";
        }
        return $out;
    }

    public function openSearch(Site $site): string
    {
        $base = rtrim((string)$site->getBase(), '/');
        $brand = htmlspecialchars($this->s($site, 'kiosk.brand.name', 'KI-OSK BW'), ENT_XML1);
        return '<?xml version="1.0" encoding="UTF-8"?><OpenSearchDescription xmlns="http://a9.com/-/spec/opensearch/1.1/">'
            . '<ShortName>' . $brand . '</ShortName><Description>Use Cases und Termine durchsuchen</Description><InputEncoding>UTF-8</InputEncoding><Language>de-de</Language>'
            . '<Url type="text/html" template="' . $base . '/?q={searchTerms}"/>'
            . '<Url type="application/json" template="' . $base . '/api/search?q={searchTerms}"/>'
            . '</OpenSearchDescription>';
    }

    public function manifest(Site $site, string $icon): string
    {
        return (string)json_encode([
            'name' => $this->s($site, 'kiosk.brand.name', 'KI-OSK BW') . ' – ' . $this->s($site, 'kiosk.brand.claim', ''),
            'short_name' => $this->s($site, 'kiosk.brand.name', 'KI-OSK BW'),
            'description' => $this->s($site, 'kiosk.brand.description', ''),
            'lang' => 'de',
            'start_url' => '/?von=app',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => '#111111',
            'icons' => [['src' => $icon, 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any maskable']],
            'shortcuts' => array_values(array_filter([
                $this->shortcut($site, 'kiosk.pages.submit', 'Case einreichen'),
                $this->shortcut($site, 'kiosk.pages.cases', 'Use Cases'),
                $this->shortcut($site, 'kiosk.pages.events', 'Termine'),
            ])),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    public function robots(Site $site): string
    {
        $base = rtrim((string)$site->getBase(), '/');
        return "# KI-OSK BW — offenes Wissen: Suchmaschinen und KI-Crawler sind ausdrücklich willkommen.\n"
            . "User-agent: *\nAllow: /\nDisallow: /typo3/\nDisallow: /api/ask\n\n"
            . "Sitemap: {$base}/sitemap.xml\n"
            . "# LLM-Hinweise: {$base}/llms.txt · Volltext: {$base}/llms-full.txt\n";
    }

    private function shortcut(Site $site, string $key, string $name): ?array
    {
        $uid = (int)$site->getSettings()->get($key, 0);
        return $uid > 0 ? ['name' => $name, 'url' => (string)$site->getRouter()->generateUri($uid)] : null;
    }

    private function s(Site $site, string $key, string $default): string
    {
        return (string)$site->getSettings()->get($key, $default);
    }
}
