<?php

declare(strict_types=1);

namespace Mk7\Mk7site\Domain;

/**
 * Feste Ordnungsachsen der Plattform (Filter, Karte, Markdown, JSON-LD, MCP).
 * Die Werte entsprechen den Select-Items der Content-Blocks-Seitentypen.
 */
final class Taxonomy
{
    /** Inhaltselemente, die eine Seite zum Use Case bzw. Termin machen */
    public const CTYPE_CASE = 'mk7_use_case';
    public const CTYPE_EVENT = 'mk7_event';

    public const APPTYPE = [
        'generativ' => 'Generative Produktion',
        'workflow' => 'Prozess- und Workflow-KI',
        'werkzeuge' => 'Eigene Werkzeuge',
        'agentisch' => 'Agentische Systeme',
    ];

    /**
     * Teilmärkte (Stand KIOS-6, Dez. 2026) — einzige Quelle für Use Case, Formulare,
     * Filter, Karte, Markdown, JSON-LD und MCP. Alte Werte: siehe MARKET_LEGACY.
     */
    public const MARKET = [
        'design' => 'Design',
        'werbung' => 'Werbung und Kommunikation',
        'medien' => 'Medien, Presse und Publishing',
        'film' => 'Film und Animation',
        'games' => 'Games',
        'musik' => 'Musik',
        'fotografie' => 'Fotografie',
        'architektur' => 'Architektur',
        'mode' => 'Mode',
        'kunst' => 'Kunst und Performing Arts',
        'xr' => 'XR/AR/VR und immersive Medien',
    ];

    /** Alte Teilmarkt-Werte (elf Teilmärkte der KKW) → neue Werte; genutzt vom Upgrade-Wizard */
    public const MARKET_LEGACY = [
        'buch' => 'medien',
        'presse' => 'medien',
        'rundfunk' => 'medien',
        'darstellende-kuenste' => 'kunst',
        'software-games' => 'games',
    ];

    public const REGION = [
        'stuttgart' => 'Stuttgart',
        'heilbronn-franken' => 'Heilbronn-Franken',
        'ostwuerttemberg' => 'Ostwürttemberg',
        'mittlerer-oberrhein' => 'Mittlerer Oberrhein',
        'rhein-neckar' => 'Rhein-Neckar',
        'nordschwarzwald' => 'Nordschwarzwald',
        'suedlicher-oberrhein' => 'Südlicher Oberrhein',
        'schwarzwald-baar-heuberg' => 'Schwarzwald-Baar-Heuberg',
        'hochrhein-bodensee' => 'Hochrhein-Bodensee',
        'neckar-alb' => 'Neckar-Alb',
        'donau-iller' => 'Donau-Iller',
        'bodensee-oberschwaben' => 'Bodensee-Oberschwaben',
        'extern' => 'außerhalb BW (Referenzfall)',
    ];

    public const EVENT_TYPE = [
        'tour' => 'Tour-Station',
        'workshop' => 'Transfer-Workshop',
        'talk' => 'Vortrag / Panel',
        'other' => 'Termin',
    ];

    public const LICENSE = [
        'cc-by-4.0' => ['CC BY 4.0', 'https://creativecommons.org/licenses/by/4.0/deed.de'],
        'cc-by-sa-4.0' => ['CC BY-SA 4.0', 'https://creativecommons.org/licenses/by-sa/4.0/deed.de'],
        'cc0-1.0' => ['CC0 1.0', 'https://creativecommons.org/publicdomain/zero/1.0/deed.de'],
        'all-rights-reserved' => ['Alle Rechte vorbehalten', ''],
    ];

    /** Tiefe der Dokumentation (KIOS-4) */
    public const DEPTH = [
        'usecase' => 'Use Case',
        'landkarte' => 'Landkarte',
    ];

    /**
     * Dokumentationsraster der Tiefe „Use Case“: acht Abschnitte in fester Reihenfolge.
     * Feld in tt_content => Überschrift. Abschnitt 8 ist zugleich der Adaptionsleitfaden.
     */
    public const RASTER = [
        'mk7_problem' => 'Problem',
        'mk7_architecture' => 'Lösungsarchitektur',
        'mk7_models' => 'Modelle und Werkzeuge',
        'mk7_effort' => 'Aufwand',
        'mk7_pitfalls' => 'Stolpersteine',
        'mk7_economics' => 'Wirtschaftlichkeit',
        'mk7_sovereignty' => 'Souveränität',
        'mk7_adapt' => 'Übertragbarkeit',
    ];

    public static function label(string $group, ?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $map = match ($group) {
            'apptype' => self::APPTYPE,
            'market' => self::MARKET,
            'region' => self::REGION,
            'depth' => self::DEPTH,
            'eventType' => self::EVENT_TYPE,
            'license' => array_map(static fn(array $l): string => $l[0], self::LICENSE),
            default => [],
        };
        return $map[$value] ?? $value;
    }

    /** @return array<string, array<string, string>> */
    public static function facets(): array
    {
        return ['apptype' => self::APPTYPE, 'market' => self::MARKET, 'region' => self::REGION];
    }
}
