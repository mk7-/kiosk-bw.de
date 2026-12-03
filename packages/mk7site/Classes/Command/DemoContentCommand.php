<?php

declare(strict_types=1);

namespace Mk7\Mk7site\Command;

use Mk7\Mk7site\Domain\Taxonomy;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Legt den kompletten Seitenbaum mit Demo-Inhalten an (fiktiv, als „Demo“ gekennzeichnet):
 * Startseite mit allen Content Blocks, 5 Use Cases, 7 Termine, Karte, Einreichung,
 * Erkenntnisse, Über, Newsletter, Kontakt, Impressum, Datenschutz, 404 – und setzt
 * die Seiten-IDs in den Site-Settings.
 *
 *   vendor/bin/typo3 mk7site:demo            (nur auf leerer Installation)
 *   vendor/bin/typo3 mk7site:demo --force    (löscht vorhandene Unterseiten vorher)
 */
#[AsCommand(name: 'mk7site:demo', description: 'Legt Seitenbaum, Demo-Use-Cases, Termine und Inhalte für KI-OSK BW an.')]
final class DemoContentCommand extends Command
{
    private const SITE = 'main';
    private int $root = 1;
    /** @var array<string, int> */
    private array $files = [];
    /** @var array<int, int> */
    private array $lastCe = [];
    private int $n = 0;

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly StorageRepository $storageRepository,
        private readonly SiteWriter $siteWriter,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('force', 'f', InputOption::VALUE_NONE, 'Vorhandene Seiten unterhalb der Startseite vorher löschen');
        $this->addOption('root', 'r', InputOption::VALUE_REQUIRED, 'UID der Startseite', '1');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        Bootstrap::initializeBackendAuthentication();
        $this->root = (int)$input->getOption('root');

        $existing = $this->connectionPool->getConnectionForTable('pages')->count('uid', 'pages', ['pid' => $this->root, 'deleted' => 0]);
        if ($existing > 0 && !$input->getOption('force')) {
            $io->error('Unter der Startseite existieren bereits Seiten. Mit --force werden sie vorher gelöscht.');
            return Command::FAILURE;
        }
        if ($existing > 0) {
            $this->wipe();
            $io->note('Vorhandene Seiten und Inhalte gelöscht.');
        }

        $io->section('Bilder erzeugen (ImageMagick, monochrom)');
        $this->createImages($io);

        $io->section('Seitenbaum');
        $this->update('pages', $this->root, [
            'title' => 'KI-OSK BW',
            'nav_title' => 'Start',
            'seo_title' => 'KI um die Ecke – KI-Use-Cases der Kreativwirtschaft BW',
            'description' => 'Dokumentierte KI-Anwendungen aus der Kultur- und Kreativwirtschaft Baden-Württembergs: offene Use Cases, Tour durch die Regionen, Transfer-Workshops.',
            'backend_layout' => 'pagets__default',
            'backend_layout_next_level' => 'pagets__default',
        ]);

        $p = [];
        $p['cases'] = $this->page(['title' => 'Use Cases', 'slug' => '/use-cases', 'description' => 'Alle dokumentierten KI-Use-Cases der Kultur- und Kreativwirtschaft Baden-Württembergs – filterbar nach Anwendungstyp, Teilmarkt und Region.'], $this->root);
        // Use Cases und Termine: normale Seite (Navigation/SEO) + Inhaltselement mit allen Daten
        $cases = [];
        $caseData = [];
        foreach (require __DIR__ . '/../../Resources/Private/Demo/cases.php' as $case) {
            $cases[] = $uid = $this->page(['title' => $case['title'], 'slug' => $case['slug']], $p['cases'], end($cases) ?: null);
            $caseData[$uid] = $case;
        }
        $p['events'] = $this->page(['title' => 'Termine', 'slug' => '/termine', 'description' => 'Tour-Stationen und Transfer-Workshops von KI-OSK BW 2027 – mit Anmeldung und Kalender.'], $this->root, $p['cases']);
        $events = [];
        $eventData = [];
        foreach (require __DIR__ . '/../../Resources/Private/Demo/events.php' as $i => $e) {
            $events[] = $uid = $this->page(['title' => $e['title'], 'slug' => $e['slug']], $p['events'], end($events) ?: null);
            $eventData[$uid] = $e + ['image' => 'imp-' . (($i % 6) + 1)];
        }
        $p['map'] = $this->page(['title' => 'Karte', 'slug' => '/karte', 'description' => 'Alle Use Cases und Tour-Stationen auf der Karte Baden-Württembergs.'], $this->root, $p['events']);
        $p['submit'] = $this->page(['title' => 'Case einreichen', 'slug' => '/einreichen', 'description' => 'Du nutzt KI in Kultur oder Kreativwirtschaft? Reich deinen Use Case in unter zwei Minuten ein.'], $this->root, $p['map']);
        $p['insights'] = $this->page(['title' => 'Erkenntnisse', 'slug' => '/erkenntnisse', 'description' => 'Musteranalyse und Ergebnis-Landkarte: Was die Use Cases gemeinsam haben.'], $this->root, $p['submit']);
        $p['patterns'] = $this->page(['title' => 'Musteranalyse', 'slug' => '/erkenntnisse/musteranalyse', 'abstract' => 'Wiederkehrende Muster, Hürden und Gelingensbedingungen über alle Use Cases hinweg.'], $p['insights']);
        $p['landscape'] = $this->page(['title' => 'Ergebnis-Landkarte', 'slug' => '/erkenntnisse/ergebnis-landkarte', 'abstract' => 'Wo in Baden-Württemberg welche KI-Anwendungen entstehen – Regionen, Teilmärkte, Anwendungstypen.'], $p['insights'], $p['patterns']);
        $p['about'] = $this->page(['title' => 'Über KI-OSK', 'slug' => '/ueber', 'description' => 'KI-OSK BW: Künstliche Intelligenz. Offen. Sichtbar. Konkret. – das Projekt, die Tour, das Team.'], $this->root, $p['insights']);
        $p['newsletter'] = $this->page(['title' => 'Newsletter', 'slug' => '/newsletter', 'nav_hide' => 1], $this->root, $p['about']);
        $p['contact'] = $this->page(['title' => 'Kontakt', 'slug' => '/kontakt', 'nav_hide' => 1], $this->root, $p['newsletter']);
        $p['imprint'] = $this->page(['title' => 'Impressum', 'slug' => '/impressum', 'nav_hide' => 1, 'no_index' => 1], $this->root, $p['contact']);
        $p['privacy'] = $this->page(['title' => 'Datenschutz', 'slug' => '/datenschutz', 'nav_hide' => 1], $this->root, $p['imprint']);
        $p['404'] = $this->page(['title' => 'Seite nicht gefunden', 'slug' => '/404', 'nav_hide' => 1, 'no_index' => 1, 'no_search' => 1], $this->root, $p['privacy']);
        $p['data'] = $this->page(['title' => 'Daten (Einreichungen, Newsletter)', 'doktype' => 254, 'slug' => '/daten'], $this->root, $p['404']);
        $io->text(sprintf('%d Seiten angelegt', count($p) + count($cases) + count($events)));

        $io->section('Inhalte');
        foreach ($caseData as $uid => $case) {
            $this->useCase($uid, $case);
        }
        foreach ($eventData as $uid => $e) {
            $this->event($uid, $e);
        }
        $this->home($p);
        $this->casesPage($p);
        $this->eventsPage($p);
        $this->mapPage($p);
        $this->submitPage($p);
        $this->insights($p);
        $this->about($p);
        $this->simple($p);
        $this->caseExtras($cases);
        $io->text(sprintf('%d Inhaltselemente angelegt', $this->n));

        $io->section('Site-Settings & Fehlerseite');
        $this->siteWriter->writeSettings(self::SITE, ['kiosk' => ['pages' => [
            'cases' => $p['cases'], 'events' => $p['events'], 'submit' => $p['submit'],
            'newsletter' => $p['newsletter'], 'contact' => $p['contact'], 'imprint' => $p['imprint'],
            'privacy' => $p['privacy'], 'submissionStorage' => $p['data'], 'newsletterStorage' => $p['data'],
        ]]]);
        $this->errorPage($p['404']);

        $io->success('Fertig. Demo-Inhalte sind mit „(Demo)“ gekennzeichnet und können im Backend ersetzt werden.');
        return Command::SUCCESS;
    }

    // -----------------------------------------------------------------
    // Seiteninhalte
    // -----------------------------------------------------------------

    private function useCase(int $pid, array $c): void
    {
        $fields = [
            'header' => $c['title'],
            'mk7_depth' => $c['mk7_depth'] ?? 'usecase',
            'mk7_summary' => $c['mk7_summary'],
            'mk7_takeaway' => $c['mk7_takeaway'] ?? '',
            'mk7_apptype' => $c['mk7_apptype'], 'mk7_market' => $c['mk7_market'],
            'mk7_maker' => $c['mk7_maker'] ?? '', 'mk7_org' => $c['mk7_org'], 'mk7_org_url' => $c['mk7_org_url'] ?? '',
            'mk7_checked' => $this->ts($c['mk7_checked'] ?? '2026-12-01 00:00'),
            'mk7_tools' => $c['mk7_tools'] ?? '',
            'mk7_prompt' => $c['mk7_prompt'] ?? '', 'mk7_license' => 'cc-by-4.0',
            'mk7_place' => $c['mk7_place'], 'mk7_region' => $c['mk7_region'], 'mk7_lat' => $c['mk7_lat'], 'mk7_lng' => $c['mk7_lng'],
        ];
        // Acht feste Abschnitte; „Modelle und Werkzeuge“ fällt in den Demos aus den Werkzeug-Schlagworten
        foreach (array_keys(Taxonomy::RASTER) as $field) {
            $fields[$field] = $c[$field] ?? '';
        }
        if ($fields['mk7_models'] === '' && ($c['mk7_tools'] ?? '') !== '' && $fields['mk7_depth'] === 'usecase') {
            $fields['mk7_models'] = '<p>Eingesetzt werden ' . htmlspecialchars((string)$c['mk7_tools']) . '.</p>';
        }
        $this->ce($pid, 'mk7_use_case', $fields, files: ['assets' => [$c['image']]]);
    }

    private function event(int $pid, array $e): void
    {
        $this->ce($pid, 'mk7_event', [
            'header' => $e['title'], 'mk7_summary' => $e['summary'], 'mk7_kind' => $e['type'],
            'mk7_start' => $this->ts($e['start']), 'mk7_end' => $this->ts($e['end']),
            'mk7_place' => $e['place'], 'mk7_address' => $e['address'], 'mk7_region' => $e['region'],
            'mk7_lat' => $e['lat'], 'mk7_lng' => $e['lng'], 'mk7_registration' => 1, 'mk7_reg_note' => $e['note'],
            'mk7_reg_deadline' => $this->ts($e['start']) - 86400 * 2,
        ], files: ['assets' => [$e['image']]]);
    }

    private function home(array $p): void
    {
        $r = $this->root;
        $this->ce($r, 'mk7_hero', [
            'mk7_label' => 'KI um die Ecke',
            'header' => 'Künstliche Intelligenz. | Offen. Sichtbar. | *Konkret.*',
            'header_layout' => 1,
            'bodytext' => '<p>Dokumentierte KI-Anwendungen aus der Kultur- und Kreativwirtschaft Baden-Württembergs – als offene Use Cases zum Nachmachen, auf Tour durch die Regionen und in Transfer-Workshops.</p>',
            'mk7_link' => 't3://page?uid=' . $p['cases'], 'mk7_link_label' => 'Use Cases entdecken',
            'mk7_link2' => 't3://page?uid=' . $p['submit'], 'mk7_link2_label' => 'Eigenen Case einreichen',
            'mk7_hero_mode' => 'type', 'mk7_text_pos' => 'bottom-left', 'mk7_height' => 'full', 'mk7_scrim' => 'soft', 'mk7_scroll_hint' => 1,
            'mk7_width' => 'full', 'mk7_pt' => '0', 'mk7_pb' => 'm', 'mk7_parallax' => '-0.08',
        ], files: ['mk7_svg' => ['kiosk-lines'], 'assets' => ['hero']]);
        $this->ce($r, 'mk7_marquee', ['header' => 'KI um die Ecke', 'mk7_speed' => 40, 'mk7_width' => 'full', 'mk7_pt' => 'xs', 'mk7_pb' => 'xs', 'mk7_theme' => 'invert', 'mk7_reveal' => '']);
        $this->ce($r, 'mk7_facts', ['mk7_label' => 'Das Projekt 2027', 'header' => 'Fünf Use Cases. | Eine Tour durchs Land.', 'mk7_pt' => 'l'], collections: ['mk7_facts' => [
            ['value' => '5', 'caption' => 'dokumentierte Use Cases', 'text' => 'Als offene, strukturierte Wissensprodukte – Markdown inklusive.'],
            ['value' => '4', 'caption' => 'Anwendungstypen', 'text' => 'Generativ, Workflow, eigene Werkzeuge, Agenten.'],
            ['value' => '11', 'caption' => 'Teilmärkte', 'text' => 'Von Musik bis Games – die ganze Kreativwirtschaft.'],
            ['value' => '6', 'caption' => 'Tour-Stationen', 'text' => 'Plus Transfer-Workshops zum Selbermachen.'],
        ]]);
        $this->ce($r, 'mk7_case_list', ['mk7_label' => 'Use Cases', 'header' => 'Was andere schon | mit KI machen', 'bodytext' => '<p>Jeder Case folgt demselben Raster – von der Ausgangslage bis zum Prompt-Gerüst zum Kopieren. <a href="t3://page?uid=' . $p['cases'] . '" class="arrow">Alle Use Cases mit Filter und Karte</a></p>', 'mk7_show_filter' => 0, 'mk7_show_map' => 0, 'mk7_view' => 'grid', 'mk7_max_items' => 6]);
        $this->ce($r, 'mk7_case_map', ['mk7_label' => 'Karte', 'header' => 'KI um die Ecke – | auch bei dir.', 'bodytext' => '<p>Use Cases und Tour-Stationen in ganz Baden-Württemberg. Die gestrichelte Linie zeigt die Route der Tour 2027.</p><p><a href="t3://page?uid=' . $p['events'] . '" class="button">Alle Termine</a></p>', 'mk7_layers' => 'both', 'mk7_route' => 1, 'mk7_theme' => 'muted', 'mk7_pt' => 'l', 'mk7_pb' => 'l']);
        $this->ce($r, 'mk7_event_list', ['mk7_label' => 'Nächste Termine', 'header' => 'Komm vorbei.', 'mk7_when' => 'upcoming', 'mk7_event_limit' => 4, 'mk7_link' => 't3://page?uid=' . $p['events'], 'mk7_link_label' => 'Alle Termine & Workshops', 'mk7_link2' => '/termine.ics', 'mk7_link2_label' => 'Kalender abonnieren']);
        $this->ce($r, 'mk7_carousel', ['mk7_label' => 'Impressionen', 'header' => 'So sieht KI | um die Ecke aus.', 'mk7_slider_mode' => 'carousel', 'mk7_per_view' => '2.5', 'mk7_nav' => 1, 'mk7_dots' => 1, 'mk7_wrap' => 0, 'mk7_counter' => 1, 'mk7_slide_ratio' => '4/3', 'mk7_pt' => 'l'], collections: ['mk7_slides' => array_map(
            fn(int $i): array => ['title' => ['Werkbank', 'Live-Demo', 'Offene Fragerunde', 'Case-Einreichung am Stand', 'Transfer-Workshop', 'Ergebnisse'][$i - 1] . ' (Demo-Bild)', 'text' => '<p>Platzhalter – Fotos der Tour folgen.</p>', '_files' => ['media' => ['imp-' . $i]]],
            range(1, 6)
        )]);
        $this->ce($r, 'mk7_text_media', ['mk7_label' => 'Nachnutzen', 'header' => 'Kopieren. Anpassen. | Ausprobieren.', 'bodytext' => '<p>Jeder Use Case kommt mit einem <strong>Adaptionsleitfaden</strong> und einem <strong>Prompt-Gerüst</strong>: Platzhalter ausfüllen, in dein eigenes KI-Modell kopieren, loslegen. Die Verarbeitung passiert bei dir – nicht auf dieser Plattform.</p><p>Und für Maschinen: jede Seite gibt es als Markdown, dazu <code>llms.txt</code>, JSON-API und Feeds.</p>', 'mk7_media_pos' => 'left', 'mk7_media_size' => 'half', 'mk7_ratio' => '4/5', 'mk7_valign' => 'center', 'mk7_parallax' => '-0.08', 'mk7_link' => '/llms.txt', 'mk7_link_label' => 'llms.txt ansehen'], files: ['assets' => ['case-2']]);
        $this->ce($r, 'mk7_prompt', ['mk7_label' => 'Probier es aus', 'header' => 'Dein erster Prompt', 'bodytext' => '<p>Fülle die Felder aus und öffne den Prompt direkt in deinem KI-Werkzeug.</p>', 'mk7_code' => "Ich arbeite in der [TEILMARKT, z. B. Musikwirtschaft] in Baden-Württemberg.\nUnser Team: [TEAMGRÖSSE] Personen, Schwerpunkt [SCHWERPUNKT].\nWiederkehrende Aufgabe, die viel Zeit kostet: [AUFGABE].\n\nSchlage mir drei konkrete Wege vor, diese Aufgabe mit KI zu unterstützen – einen generativen, einen mit Workflow-Automatisierung und einen mit einem kleinen eigenen Werkzeug. Nenne jeweils Aufwand, Risiken und einen ersten Schritt für morgen.", 'mk7_code_lang' => 'prompt', 'mk7_theme' => 'muted', 'mk7_pt' => 'l', 'mk7_pb' => 'l']);
        $this->ce($r, 'mk7_accordion', ['mk7_label' => 'FAQ', 'header' => 'Fragen & Antworten', 'mk7_is_faq' => 1, 'mk7_exclusive' => 1], collections: ['mk7_faq' => [
            ['title' => 'Was ist KI-OSK BW?', 'text' => '<p>Ein Projekt, das dokumentierte KI-Anwendungen aus der Kultur- und Kreativwirtschaft Baden-Württembergs sichtbar und nachnutzbar macht – mit offenen Use Cases, einer Tour durch die Regionen und Transfer-Workshops.</p>', 'open' => 1],
            ['title' => 'Kann ich die Use Cases frei nutzen?', 'text' => '<p>Ja. Die Dokumentationen stehen unter offener Lizenz (in der Regel CC BY 4.0). Jeder Case ist als Markdown abrufbar und kann direkt in ein eigenes KI-Modell übernommen werden.</p>'],
            ['title' => 'Verarbeitet die Plattform meine Daten mit KI?', 'text' => '<p>Nein. Prompt-Gerüste füllst du in deinem Browser aus und nutzt sie in deinem eigenen KI-Werkzeug. „Frag KI-OSK“ durchsucht nur die öffentlichen Plattforminhalte – ohne KI-Modell, alles bleibt auf dem Server.</p>'],
            ['title' => 'Wie reiche ich einen eigenen Use Case ein?', 'text' => '<p>Über das kurze Formular – auf dem Handy in unter zwei Minuten, per QR-Code direkt an den Tour-Stationen. Diktieren statt Tippen funktioniert über die Mikrofon-Taste der Tastatur.</p>'],
            ['title' => 'Was kostet die Teilnahme an Tour und Workshops?', 'text' => '<p>Nichts. Das Projekt wird vom Land Baden-Württemberg gefördert. Für Workshops ist eine Anmeldung nötig, weil die Plätze begrenzt sind.</p>'],
        ]]);
        $this->ce($r, 'mk7_callout', ['mk7_label' => 'Mitmachen', 'header' => 'Du nutzt schon KI? | Zeig es uns.', 'bodytext' => '<p>Reich deinen Use Case ein – kurz, mobil, ohne Anmeldung. Die besten werden dokumentiert und gehen mit auf Tour.</p>', 'mk7_link' => 't3://page?uid=' . $p['submit'], 'mk7_link_label' => 'Use Case einreichen', 'mk7_qr' => 1, 'mk7_theme' => 'invert', 'mk7_pt' => 'xl', 'mk7_pb' => 'xl'], files: ['mk7_callout_svg' => ['kiosk-mark']]);
        $this->ce($r, 'mk7_form', ['mk7_label' => 'Newsletter', 'header' => 'Nichts verpassen.', 'bodytext' => '<p>Neue Use Cases, nächste Stationen, Workshop-Plätze – etwa einmal im Monat.</p>', 'mk7_form_id' => 'Newsletter']);
        $this->ce($r, 'mk7_logos', ['mk7_label' => 'Gefördert & getragen von', 'header' => '', 'mk7_logos_mono' => 1, 'mk7_pt' => 's', 'mk7_pb' => 'l'], collections: ['mk7_logos' => [
            ['name' => 'Förderer (Platzhalter-Logo)', '_files' => ['logo' => ['logo-1']]],
            ['name' => 'Träger (Platzhalter-Logo)', '_files' => ['logo' => ['logo-2']]],
            ['name' => 'Partner (Platzhalter-Logo)', '_files' => ['logo' => ['logo-3']]],
        ]]);
    }

    private function casesPage(array $p): void
    {
        $this->ce($p['cases'], 'mk7_case_list', ['mk7_label' => 'Use Cases', 'header' => 'Alle Use Cases', 'header_layout' => 1, 'bodytext' => '<p class="lead">Filtere nach Anwendungstyp, Teilmarkt und Region – oder such nach Werkzeugen und Orten. Jede Auswahl hat eine eigene URL zum Teilen.</p>', 'mk7_show_filter' => 1, 'mk7_show_map' => 1, 'mk7_map_events' => 1, 'mk7_view' => 'grid', 'mk7_pb' => 'l']);
        $this->ce($p['cases'], 'mk7_callout', ['header' => 'Dein Case fehlt?', 'bodytext' => '<p>Reich ihn ein – in unter zwei Minuten.</p>', 'mk7_link' => 't3://page?uid=' . $p['submit'], 'mk7_link_label' => 'Use Case einreichen', 'mk7_theme' => 'muted', 'mk7_pt' => 'l', 'mk7_pb' => 'l']);
    }

    private function eventsPage(array $p): void
    {
        $this->ce($p['events'], 'mk7_text', ['mk7_label' => 'Tour & Workshops 2027', 'header' => 'Termine', 'header_layout' => 1, 'bodytext' => '<p class="lead">KI-OSK kommt zu dir: Tour-Stationen in sechs Regionen und Transfer-Workshops, in denen du einen Use Case auf deine Arbeit überträgst. Alle Termine gibt es auch als <a href="/termine.ics">Kalender-Abo (iCal)</a>.</p>', 'mk7_pb' => 's']);
        $this->ce($p['events'], 'mk7_event_list', ['header' => 'Kommende Termine', 'header_layout' => 100, 'mk7_when' => 'upcoming', 'mk7_pt' => 's']);
        $this->ce($p['events'], 'mk7_case_map', ['mk7_label' => 'Route', 'header' => 'Die Tour auf der Karte', 'mk7_layers' => 'events', 'mk7_route' => 1, 'mk7_theme' => 'muted', 'mk7_pt' => 'l', 'mk7_pb' => 'l']);
        $this->ce($p['events'], 'mk7_event_list', ['mk7_label' => 'Archiv', 'header' => 'Vergangene Termine', 'mk7_when' => 'past']);
    }

    private function mapPage(array $p): void
    {
        $this->ce($p['map'], 'mk7_case_map', ['mk7_label' => 'Baden-Württemberg', 'header' => 'Karte', 'header_layout' => 1, 'bodytext' => '<p class="lead">Alle verorteten Use Cases (gefüllt) und Tour-Stationen (Ring). Ohne Kartenkacheln, ohne Drittanbieter – deine IP-Adresse bleibt hier.</p>', 'mk7_layers' => 'both', 'mk7_route' => 1, 'mk7_pb' => 'l']);
    }

    private function submitPage(array $p): void
    {
        $this->ce($p['submit'], 'mk7_form', ['mk7_label' => 'Mitmachen', 'header' => 'Use Case | einreichen', 'header_layout' => 1, 'bodytext' => '<p class="lead">Du nutzt KI in Kultur oder Kreativwirtschaft? Erzähl uns davon – in unter zwei Minuten.</p><p>Stichworte reichen. Am Handy kannst du über die Mikrofon-Taste deiner Tastatur diktieren. Wir melden uns mit Rückfragen.</p>', 'mk7_form_id' => 'CaseEinreichung', 'mk7_pb' => 'l']);
    }

    private function insights(array $p): void
    {
        $this->ce($p['insights'], 'mk7_text', ['mk7_label' => 'Erkenntnisse', 'header' => 'Was wir aus | den Cases lernen', 'header_layout' => 1, 'bodytext' => '<p class="lead">Über die einzelnen Cases hinaus: wiederkehrende Muster, Gelingensbedingungen und eine Landkarte der Ergebnisse. Diese Seiten wachsen mit dem Projekt.</p>']);
        $this->ce($p['insights'], 'mk7_subpages', ['header' => 'Auswertungen', 'header_layout' => 100]);

        $this->ce($p['patterns'], 'mk7_text', ['mk7_label' => 'Erkenntnisse', 'header' => 'Musteranalyse', 'header_layout' => 1, 'bodytext' => '<p class="lead">Vorläufige Auswertung über alle dokumentierten Use Cases (Demo-Inhalt, wird 2027 redaktionell erstellt).</p>', 'mk7_text_cols' => '1']);
        $this->ce($p['patterns'], 'mk7_facts', ['header' => 'Auf einen Blick', 'header_layout' => 100], collections: ['mk7_facts' => [
            ['value' => '4 von 5', 'caption' => 'Cases starten mit einem Engpass', 'text' => 'nicht mit der Technologie.'],
            ['value' => '3', 'caption' => 'Cases laufen lokal', 'text' => 'auf eigener Hardware – Datenschutz als Treiber.'],
            ['value' => '100 %', 'caption' => 'mit menschlicher Prüfung', 'text' => 'KI schlägt vor, Menschen entscheiden.'],
        ]]);
        $this->ce($p['patterns'], 'mk7_steps', ['mk7_label' => 'Muster', 'header' => 'Fünf Gelingensbedingungen', 'mk7_steps_layout' => 'rows'], collections: ['mk7_steps' => [
            ['title' => 'Mit dem Engpass beginnen', 'meta' => 'Alle Cases', 'text' => '<p>Erfolgreiche Teams benennen zuerst eine konkrete, wiederkehrende Aufgabe – nicht „wir wollen KI machen“.</p>'],
            ['title' => 'Klein anfangen, sichtbar machen', 'meta' => 'Pilot vor Rollout', 'text' => '<p>Eine Vorstellung, eine Sendung, ein Projekt: Der erste Durchlauf schafft Vertrauen im Team.</p>'],
            ['title' => 'Menschen im Prozess halten', 'meta' => 'Review & Verantwortung', 'text' => '<p>Jeder Case hat eine klar benannte Prüfinstanz – Lektorat, Dramaturgie, Community.</p>'],
            ['title' => 'Daten bewusst führen', 'meta' => 'Lokal oder EU', 'text' => '<p>Die Frage „wo landen unsere Daten?“ entscheidet oft über die Werkzeugwahl.</p>'],
            ['title' => 'Dokumentieren, teilen, wiederholen', 'meta' => 'Transfer', 'text' => '<p>Wer den eigenen Ablauf aufschreibt, verbessert ihn – und macht ihn für andere nutzbar.</p>'],
        ]]);

        $this->ce($p['landscape'], 'mk7_text', ['mk7_label' => 'Erkenntnisse', 'header' => 'Ergebnis-Landkarte', 'header_layout' => 1, 'bodytext' => '<p class="lead">Wo in Baden-Württemberg welche KI-Anwendungen entstehen – und welche Teilmärkte schon weit sind.</p>']);
        $this->ce($p['landscape'], 'mk7_case_map', ['header' => 'Use Cases nach Region', 'mk7_layers' => 'cases', 'mk7_route' => 0, 'bodytext' => '<p>Marker anklicken für Kurzinfo und Link zum Case.</p>']);
        $this->ce($p['landscape'], 'mk7_case_list', ['header' => 'Nach Anwendungstyp', 'mk7_show_filter' => 1, 'mk7_show_map' => 0, 'mk7_view' => 'list']);
    }

    private function about(array $p): void
    {
        $a = $p['about'];
        $this->ce($a, 'mk7_hero', ['mk7_label' => 'Über das Projekt', 'header' => 'Künstliche Intelligenz. | Offen. Sichtbar. Konkret.', 'header_layout' => 1, 'bodytext' => '<p>KI-OSK BW macht sichtbar, wie Kreative in Baden-Württemberg KI heute schon einsetzen – und hilft anderen, es ihnen gleichzutun.</p>', 'mk7_hero_mode' => 'cover', 'mk7_text_pos' => 'bottom-left', 'mk7_height' => 'tall', 'mk7_scrim' => 'soft', 'mk7_width' => 'full', 'mk7_pt' => '0', 'mk7_pb' => '0', 'mk7_parallax' => '-0.1'], files: ['assets' => ['imp-3']]);
        $this->ce($a, 'mk7_text', ['mk7_label' => 'Idee', 'header' => 'KI um die Ecke', 'bodytext' => '<p>Zwischen Hype und Skepsis fehlt oft das Konkrete: Wer macht was, mit welchem Werkzeug, mit welchem Aufwand – und was kam dabei heraus? KI-OSK BW dokumentiert genau das, in einem festen Raster, offen lizenziert und maschinenlesbar.</p><p>2027 geht das Projekt mit einer mobilen Tour in fünf bis sechs Regionen, Transfer-Workshops und dieser Plattform als zentralem Ort an den Start.</p>', 'mk7_text_cols' => 'aside', 'mk7_pt' => 'l']);
        $this->ce($a, 'mk7_steps', ['mk7_label' => 'Ablauf 2027', 'header' => 'Das Projektjahr', 'mk7_steps_layout' => 'columns'], collections: ['mk7_steps' => [
            ['title' => 'Plattform live', 'meta' => 'Januar 2027', 'text' => '<p>Use Cases, Termine, Einreichung.</p>'],
            ['title' => 'Tour startet', 'meta' => 'Februar 2027 · Stuttgart', 'text' => '<p>Erste Station, danach monatlich in einer neuen Region.</p>'],
            ['title' => 'Vollausbau', 'meta' => 'April 2027', 'text' => '<p>Filter, Karte, Adaptionsfunktion, Musteranalyse.</p>'],
            ['title' => 'Transfer', 'meta' => 'ab Mai 2027', 'text' => '<p>Workshops, Ergebnis-Landkarte, Weiterbetrieb.</p>'],
        ]]);
        $this->ce($a, 'mk7_quote', ['bodytext' => 'Wir wollen nicht über KI reden, sondern zeigen, was im Nachbarbüro schon funktioniert – und wie man es selbst ausprobiert.', 'mk7_author' => 'Alex Beispiel', 'mk7_role' => 'structureffect, Projektleitung (Demo-Zitat)', 'mk7_theme' => 'muted', 'mk7_pt' => 'l', 'mk7_pb' => 'l']);
        $this->ce($a, 'mk7_cards', ['mk7_label' => 'Mehr', 'header' => 'Weiter geht’s', 'mk7_card_cols' => 3, 'mk7_variant' => 'lined', 'mk7_card_ratio' => '4/3'], collections: ['mk7_cards' => [
            ['label' => 'Entdecken', 'title' => 'Alle Use Cases', 'text' => 'Filtern nach Anwendungstyp, Teilmarkt und Region.', 'link' => 't3://page?uid=' . $p['cases'], '_files' => ['media' => ['case-1']]],
            ['label' => 'Vor Ort', 'title' => 'Tour & Workshops', 'text' => 'Sechs Stationen, Transfer-Workshops, kostenfrei.', 'link' => 't3://page?uid=' . $p['events'], '_files' => ['media' => ['imp-2']]],
            ['label' => 'Mitmachen', 'title' => 'Case einreichen', 'text' => 'In unter zwei Minuten – auch per Diktat.', 'link' => 't3://page?uid=' . $p['submit'], '_files' => ['media' => ['imp-5']]],
        ]]);
        $this->ce($a, 'mk7_media', ['mk7_label' => 'Galerie', 'header' => 'Bildsprache (Platzhalter)', 'mk7_gallery' => 'mosaic', 'mk7_media_ratio' => '4/3', 'mk7_media_caption' => 0, 'mk7_lightbox' => 1], files: ['assets' => ['imp-1', 'imp-4', 'imp-6', 'case-3', 'case-5']]);
    }

    private function simple(array $p): void
    {
        $this->ce($p['newsletter'], 'mk7_form', ['mk7_label' => 'Newsletter', 'header' => 'Neues von KI-OSK', 'header_layout' => 1, 'bodytext' => '<p class="lead">Neue Use Cases, nächste Stationen, freie Workshop-Plätze – etwa einmal im Monat. Mit Double-Opt-in, jederzeit abbestellbar.</p>', 'mk7_form_id' => 'Newsletter', 'mk7_pb' => 'l']);
        $this->ce($p['contact'], 'mk7_form', ['mk7_label' => 'Kontakt', 'header' => 'Schreib uns.', 'header_layout' => 1, 'bodytext' => '<p class="lead">Fragen zum Projekt, zur Tour oder zu einem Use Case?</p><p>structureffect · Stuttgart<br><a href="mailto:kontakt@kiosk-bw.de">kontakt@kiosk-bw.de</a></p>', 'mk7_form_id' => 'Kontakt', 'mk7_pb' => 'l']);
        $this->ce($p['imprint'], 'mk7_text', ['header' => 'Impressum', 'header_layout' => 1, 'bodytext' => '<p><strong>Platzhalter – Text wird von structureffect geliefert.</strong></p><h2>Angaben gemäß § 5 DDG</h2><p>structureffect<br>Alex Beispiel<br>[Straße Nr.]<br>[PLZ] Stuttgart</p><h2>Kontakt</h2><p>E-Mail: kontakt@kiosk-bw.de</p><h2>Förderung</h2><p>Gefördert durch das Ministerium für Wirtschaft, Arbeit und Tourismus Baden-Württemberg.</p><h2>Lizenz der Inhalte</h2><p>Die Use-Case-Dokumentationen stehen, soweit nicht anders angegeben, unter CC BY 4.0.</p>', 'mk7_pb' => 'l']);
        $this->ce($p['privacy'], 'mk7_text', ['header' => 'Datenschutz', 'header_layout' => 1, 'bodytext' => '<p><strong>Platzhalter – Text wird von structureffect bzw. Datenschutzberatung geliefert.</strong> Technische Eckdaten für die Erstellung:</p><ul><li>Hosting in Deutschland/EU, Auftragsverarbeitungsvertrag.</li><li>Keine externen CDNs: Schriften, Skripte und Karte werden lokal ausgeliefert.</li><li>Karte als eigenes SVG – keine Kartenkacheln von Drittanbietern. Optional „Detailkarte laden“: erst nach Klick werden Kacheln von basemap.de (Bundesamt für Kartographie und Geodäsie) geladen, dabei wird die IP-Adresse an den BKG-Server übertragen; die Auswahl wird nur im Browser (localStorage) gespeichert und ist widerrufbar.</li><li>Web-Analyse mit selbst gehostetem Matomo, cookielos.</li><li>YouTube/Vimeo erst nach Klick (Zwei-Klick-Lösung, youtube-nocookie).</li><li>Formulare: Einreichung, Anmeldung, Kontakt, Newsletter (Double-Opt-in) – Speicherung im CMS.</li><li>Suche und „Frag KI-OSK“: laufen vollständig auf dem eigenen Server, ohne KI-Modell und ohne Drittanbieter; die Frage wird nicht gespeichert.</li><li>Sprachsteuerung: nutzt die Spracherkennung des Browsers; je nach Browser verarbeitet der Hersteller das Audio. Nutzer:innen werden vor der ersten Nutzung darauf hingewiesen.</li><li>Vorlesen: Sprachsynthese des Geräts, lokal.</li></ul>', 'mk7_pb' => 'l']);
        $this->ce($p['404'], 'mk7_hero', ['mk7_label' => '404', 'header' => 'Hier ist | nichts um die Ecke.', 'header_layout' => 1, 'bodytext' => '<p>Die Seite gibt es nicht (mehr). Drück <kbd>/</kbd> zum Suchen – oder starte bei den Use Cases.</p>', 'mk7_link' => 't3://page?uid=' . $p['cases'], 'mk7_link_label' => 'Zu den Use Cases', 'mk7_link2' => 't3://page?uid=' . $this->root, 'mk7_link2_label' => 'Startseite', 'mk7_hero_mode' => 'type', 'mk7_text_pos' => 'center-left', 'mk7_height' => 'tall', 'mk7_width' => 'full'], files: ['mk7_svg' => ['kiosk-lines']]);
    }

    /** Ein zusätzlicher Inhaltsblock je Use Case (zeigt: Raster + freie Blöcke kombinierbar) */
    private function caseExtras(array $cases): void
    {
        foreach ($cases as $i => $uid) {
            if ($i % 2 === 0) {
                $this->ce($uid, 'mk7_quote', ['bodytext' => ['Erst als wir den Ablauf aufgeschrieben hatten, wussten wir, wo die KI wirklich hilft.', 'Die KI macht den ersten Entwurf. Die Entscheidung bleibt bei uns.', 'Das Beste daran: Wir haben endlich Zeit für die eigentliche Arbeit.'][$i / 2 % 3], 'mk7_author' => 'Projektteam', 'mk7_role' => 'Demo-Zitat', 'mk7_theme' => 'muted', 'mk7_pt' => 'l', 'mk7_pb' => 'l']);
            } else {
                $this->ce($uid, 'mk7_media', ['header' => 'Einblicke', 'mk7_label' => 'Bilder', 'mk7_gallery' => '3', 'mk7_media_ratio' => '4/3', 'mk7_lightbox' => 1], files: ['assets' => ['imp-' . ($i + 1), 'imp-' . ($i + 2), 'imp-' . ($i + 3)]]);
            }
        }
    }

    // -----------------------------------------------------------------
    // Helfer
    // -----------------------------------------------------------------

    /** @param array<string, list<string>> $files */
    private function page(array $fields, int $parent, ?int $after = null, array $files = []): int
    {
        $fields += ['doktype' => 1, 'hidden' => 0];
        $data = ['pages' => ['NEWpage' => $fields + ['pid' => $after ? -$after : $parent]]];
        $data = $this->attachFiles($data, 'pages', 'NEWpage', $files, $parent);
        return $this->process($data, 'NEWpage');
    }

    /**
     * @param array<string, list<string>> $files
     * @param array<string, list<array<string, mixed>>> $collections
     */
    private function ce(int $pid, string $ctype, array $fields, array $files = [], array $collections = []): int
    {
        $fields = $fields + ['header' => '', 'mk7_width' => 'limited', 'mk7_pt' => 'm', 'mk7_pb' => 'm', 'mk7_reveal' => 'rise', 'mk7_layout' => 'grid'];
        $fields['CType'] = $ctype;
        $fields['colPos'] = 0;
        $fields['pid'] = isset($this->lastCe[$pid]) ? -$this->lastCe[$pid] : $pid;
        $data = ['tt_content' => ['NEWce' => $fields]];
        $data = $this->attachFiles($data, 'tt_content', 'NEWce', $files, $pid);
        foreach ($collections as $column => $rows) {
            $ids = [];
            foreach ($rows as $i => $row) {
                $id = 'NEW' . substr(md5($column . $i . microtime()), 0, 12);
                $rowFiles = $row['_files'] ?? [];
                unset($row['_files']);
                $data[$column][$id] = $row + ['pid' => $pid];
                $data = $this->attachFiles($data, $column, $id, $rowFiles, $pid);
                $ids[] = $id;
            }
            $data['tt_content']['NEWce'][$column] = implode(',', $ids);
        }
        $uid = $this->process($data, 'NEWce');
        $this->lastCe[$pid] = $uid;
        $this->n++;
        return $uid;
    }

    private function attachFiles(array $data, string $table, string $id, array $files, int $pid): array
    {
        foreach ($files as $field => $names) {
            $refs = [];
            foreach ($names as $i => $name) {
                if (!isset($this->files[$name])) {
                    continue;
                }
                $refId = 'NEW' . substr(md5($table . $id . $field . $i . microtime()), 0, 12);
                $data['sys_file_reference'][$refId] = [
                    'uid_local' => $this->files[$name],
                    'pid' => $pid,
                    'alternative' => str_starts_with($name, 'logo') ? '' : 'Abstraktes Schwarz-Weiß-Motiv (Platzhalterbild)',
                ];
                $refs[] = $refId;
            }
            if ($refs !== []) {
                $data[$table][$id][$field] = implode(',', $refs);
            }
        }
        return $data;
    }

    private function process(array $data, string $newId): int
    {
        // Kind-Datensätze (Dateireferenzen, Collections) vor den Eltern verarbeiten,
        // damit der DataHandler die Inline-Relationen direkt auflösen kann
        uksort($data, static fn(string $a, string $b): int => (int)in_array($a, ['pages', 'tt_content'], true) <=> (int)in_array($b, ['pages', 'tt_content'], true));
        $dh = GeneralUtility::makeInstance(DataHandler::class);
        $dh->start($data, []);
        $dh->process_datamap();
        if ($dh->errorLog !== []) {
            throw new \RuntimeException(implode("\n", $dh->errorLog));
        }
        return (int)($dh->substNEWwithIDs[$newId] ?? 0);
    }

    private function update(string $table, int $uid, array $fields): void
    {
        $dh = GeneralUtility::makeInstance(DataHandler::class);
        $dh->start([$table => [$uid => $fields]], []);
        $dh->process_datamap();
    }

    private function wipe(): void
    {
        $uids = $this->connectionPool->getConnectionForTable('pages')->select(['uid'], 'pages', ['pid' => $this->root, 'deleted' => 0])->fetchFirstColumn();
        $cmd = ['pages' => []];
        foreach ($uids as $uid) {
            $cmd['pages'][$uid] = ['delete' => 1];
        }
        $ces = $this->connectionPool->getConnectionForTable('tt_content')->select(['uid'], 'tt_content', ['pid' => $this->root, 'deleted' => 0])->fetchFirstColumn();
        foreach ($ces as $uid) {
            $cmd['tt_content'][$uid] = ['delete' => 1];
        }
        $dh = GeneralUtility::makeInstance(DataHandler::class);
        $dh->deleteTree = true;
        $dh->start([], $cmd);
        $dh->process_cmdmap();
    }

    private function ts(string $date): int
    {
        return (new \DateTimeImmutable($date, new \DateTimeZone('Europe/Berlin')))->getTimestamp();
    }

    private function createImages(SymfonyStyle $io): void
    {
        $dir = Environment::getPublicPath() . '/fileadmin/kiosk-demo/';
        GeneralUtility::mkdir_deep($dir);
        $magick = is_executable('/usr/bin/magick') ? '/usr/bin/magick' : 'convert';
        $jobs = ['hero' => [2400, 1500, 11]];
        foreach (range(1, 5) as $i) {
            $jobs['case-' . $i] = [1600, 1000, 20 + $i];
        }
        foreach (range(1, 8) as $i) {
            $jobs['imp-' . $i] = [1600, 1200, 40 + $i];
        }
        foreach ($jobs as $name => [$w, $h, $seed]) {
            $file = $dir . $name . '.jpg';
            if (!is_file($file)) {
                // Plasma-Fraktal → Graustufen → weich + kontrastreich: ruhige, monochrome Platzhalter
                $cmd = sprintf(
                    '%s -size %dx%d -seed %d plasma:fractal -colorspace Gray -blur 0x%d -sigmoidal-contrast %dx%d%% -modulate %d -quality 84 %s 2>&1',
                    $magick, $w, $h, $seed, 2 + $seed % 5, 4 + $seed % 4, 35 + $seed % 30, 95 + $seed % 15, escapeshellarg($file)
                );
                exec($cmd, $out, $code);
                if ($code !== 0) {
                    $io->warning('ImageMagick: ' . implode(' ', $out));
                }
            }
        }
        // SVGs: Linien-Backdrop (Hero), Marke (Callout), Logo-Platzhalter
        file_put_contents($dir . 'kiosk-lines.svg', $this->svgLines());
        file_put_contents($dir . 'kiosk-mark.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 800" preserveAspectRatio="xMaxYMid slice"><g fill="none" stroke="currentColor" stroke-width="1.5">' . implode('', array_map(static fn(int $r): string => '<circle cx="640" cy="400" r="' . $r . '"/>', range(40, 640, 40))) . '</g></svg>');
        foreach ([1 => 'FÖRDERER', 2 => 'TRÄGER', 3 => 'PARTNER'] as $i => $label) {
            file_put_contents($dir . 'logo-' . $i . '.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 260 60" width="260" height="60"><rect x="1" y="1" width="58" height="58" rx="8" fill="none" stroke="#111" stroke-width="2"/><path d="M14 44 30 16 46 44Z" fill="#111"/><text x="72" y="28" font-family="Arial, sans-serif" font-size="15" font-weight="700" fill="#111">LOGO ' . $label . '</text><text x="72" y="46" font-family="Arial, sans-serif" font-size="12" fill="#111">Platzhalter</text></svg>');
        }

        $storage = $this->storageRepository->getDefaultStorage();
        foreach (glob($dir . '*.{jpg,svg}', GLOB_BRACE) ?: [] as $path) {
            $name = pathinfo($path, PATHINFO_FILENAME);
            $file = $storage->getFile('/kiosk-demo/' . basename($path));
            $this->files[$name] = $file->getUid();
        }
        $io->text(sprintf('%d Dateien bereit (fileadmin/kiosk-demo/)', count($this->files)));
    }

    private function svgLines(): string
    {
        $paths = '';
        for ($i = 0; $i < 28; $i++) {
            $y = 60 + $i * 34;
            $amp = 18 + ($i % 7) * 9;
            $paths .= sprintf('<path d="M-40 %d C 400 %d, 800 %d, 1240 %d S 1900 %d, 2040 %d"/>', $y, $y - $amp, $y + $amp * 1.6, $y, $y - $amp, $y + 10);
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 2000 1100" preserveAspectRatio="xMidYMid slice"><g fill="none" stroke="currentColor" stroke-width="1.4">' . $paths . '</g></svg>';
    }

    private function errorPage(int $uid): void
    {
        $file = Environment::getConfigPath() . '/sites/' . self::SITE . '/config.yaml';
        $yaml = (string)file_get_contents($file);
        $block = "errorHandling:\n  -\n    errorCode: 404\n    errorHandler: Page\n    errorContentSource: 't3://page?uid={$uid}'\n";
        // vorhandenen errorHandling-Block (inkl. Einrückung) ersetzen
        $yaml = preg_replace('/^errorHandling:.*?(?=^\S)/ms', $block, $yaml, 1, $count) ?? $yaml;
        if ($count === 0) {
            $yaml = rtrim($yaml) . "\n" . $block;
        }
        file_put_contents($file, $yaml);
    }
}
