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

    public const MARKET = [
        'musik' => 'Musikwirtschaft',
        'buch' => 'Buchmarkt',
        'kunst' => 'Kunstmarkt',
        'film' => 'Filmwirtschaft',
        'rundfunk' => 'Rundfunkwirtschaft',
        'darstellende-kuenste' => 'Markt für darstellende Künste',
        'design' => 'Designwirtschaft',
        'architektur' => 'Architekturmarkt',
        'presse' => 'Pressemarkt',
        'werbung' => 'Werbemarkt',
        'software-games' => 'Software- / Games-Industrie',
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
    ];

    public const STATUS = [
        'pilot' => 'Experiment / Pilot',
        'einsatz' => 'Im Einsatz',
        'skaliert' => 'Skaliert / Standard',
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

    /** Standard-Abschnitte des Dokumentationsrasters (Vorschläge im Backend, Demo-Inhalte) */
    public const RASTER = [
        'Ausgangslage & Problem',
        'Lösung & Umsetzung',
        'Ergebnis & Wirkung',
        'Aufwand, Kosten & Ressourcen',
        'Learnings & Stolpersteine',
        'Recht, Daten & Ethik',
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
            'status' => self::STATUS,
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
