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
 * Inhalte nach Figma (03.12.2026): Startseite, 5 Use Cases, 7 Termine (einer „Datum folgt“), Events,
 * Workshops, Einreichen + Danke, Über, Karte, Erkenntnisse, Newsletter, Kontakt, Impressum, Datenschutz, 404,
 * Bausteine-Ordner mit Störer – und setzt
 * die Seiten-IDs in den Site-Settings.
 *
 *   vendor/bin/typo3 mk7site:demo            (nur auf leerer Installation)
 *   vendor/bin/typo3 mk7site:demo --force    (löscht vorhandene Unterseiten vorher)
 */
#[AsCommand(name: 'mk7site:demo', description: 'Legt Seitenbaum, Demo-Use-Cases, Termine und Inhalte für KI-osk BW an.')]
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
            'title' => 'KI-osk BW',
            'nav_title' => 'Start',
            'seo_title' => 'KI um die Ecke – KI-Use-Cases der Kreativwirtschaft BW',
            'description' => 'Dokumentierte KI-Anwendungen aus der Kultur- und Kreativwirtschaft Baden-Württembergs: offene Use Cases, Tour durch die Regionen, Transfer-Workshops.',
            'backend_layout' => 'pagets__default',
            'backend_layout_next_level' => 'pagets__default',
        ]);

        $p = [];
        $p['cases'] = $this->page(['title' => 'Use Cases', 'slug' => '/use-cases', 'description' => 'Dokumentierte KI-Anwendungen aus der Kultur- und Kreativwirtschaft Baden-Württembergs – filterbar nach Anwendungstyp, Teilmarkt und Region.'], $this->root);
        // Use Cases und Termine: normale Seite (Navigation/SEO) + Inhaltselement mit allen Daten
        $cases = [];
        $caseData = [];
        foreach (require __DIR__ . '/../../Resources/Private/Demo/cases.php' as $case) {
            $cases[] = $uid = $this->page(['title' => $case['title'], 'slug' => $case['slug']], $p['cases'], end($cases) ?: null);
            $caseData[$uid] = $case;
        }
        $p['events'] = $this->page(['title' => 'Events', 'slug' => '/termine', 'description' => 'Stationen, Transfer-Workshops und Präsentationen des KI-osk BW – mit Anmeldung und Kalender.'], $this->root, $p['cases']);
        $events = [];
        $eventData = [];
        foreach (require __DIR__ . '/../../Resources/Private/Demo/events.php' as $i => $e) {
            $events[] = $uid = $this->page(['title' => $e['title'], 'slug' => $e['slug']], $p['events'], end($events) ?: null);
            $eventData[$uid] = $e + ['image' => 'imp-' . (($i % 6) + 1)];
        }
        $p['workshops'] = $this->page(['title' => 'Workshops', 'slug' => '/workshops', 'description' => 'Transfer-Workshops: einen Use Case auf das eigene Büro, Studio oder Ensemble übertragen.'], $this->root, $p['events']);
        $p['insights'] = $this->page(['title' => 'Erkenntnisse', 'slug' => '/erkenntnisse', 'nav_hide' => 1, 'description' => 'Musteranalyse und Ergebnis-Landkarte: Was die Use Cases gemeinsam haben.'], $this->root, $p['workshops']);
        $p['patterns'] = $this->page(['title' => 'Musteranalyse', 'slug' => '/erkenntnisse/musteranalyse', 'abstract' => 'Wiederkehrende Muster, Hürden und Gelingensbedingungen über alle Use Cases hinweg.'], $p['insights']);
        $p['landscape'] = $this->page(['title' => 'Ergebnis-Landkarte', 'slug' => '/erkenntnisse/ergebnis-landkarte', 'abstract' => 'Wo in Baden-Württemberg welche KI-Anwendungen entstehen – Regionen, Teilmärkte, Anwendungstypen.'], $p['insights'], $p['patterns']);
        $p['about'] = $this->page(['title' => 'Über den KI-osk', 'nav_title' => 'KI-osk BW', 'slug' => '/ueber', 'description' => 'KI-osk BW zeigt, womit die Kultur- und Kreativwirtschaft in Baden-Württemberg schon arbeitet. Zum Nachnutzen und Übertragen.'], $this->root, $p['insights']);
        $p['map'] = $this->page(['title' => 'Karte', 'slug' => '/karte', 'nav_hide' => 1, 'description' => 'Alle Use Cases und Stationen auf der Karte Baden-Württembergs.'], $this->root, $p['about']);
        $p['submit'] = $this->page(['title' => 'Case einreichen', 'slug' => '/einreichen', 'nav_hide' => 1, 'description' => 'Was liegt bei dir in der Auslage? Reich deinen KI-Use-Case ein, am Handy in unter zwei Minuten.'], $this->root, $p['map']);
        $p['thanks'] = $this->page(['title' => 'Danke', 'slug' => '/einreichen/danke', 'nav_hide' => 1, 'no_index' => 1, 'no_search' => 1], $p['submit']);
        $p['newsletter'] = $this->page(['title' => 'Newsletter', 'slug' => '/newsletter', 'nav_hide' => 1], $this->root, $p['submit']);
        $p['contact'] = $this->page(['title' => 'Kontakt', 'slug' => '/kontakt', 'nav_hide' => 1], $this->root, $p['newsletter']);
        $p['imprint'] = $this->page(['title' => 'Impressum', 'slug' => '/impressum', 'nav_hide' => 1, 'no_index' => 1], $this->root, $p['contact']);
        $p['privacy'] = $this->page(['title' => 'Datenschutz', 'slug' => '/datenschutz', 'nav_hide' => 1], $this->root, $p['imprint']);
        $p['404'] = $this->page(['title' => 'Seite nicht gefunden', 'slug' => '/404', 'nav_hide' => 1, 'no_index' => 1, 'no_search' => 1], $this->root, $p['privacy']);
        $p['data'] = $this->page(['title' => 'Daten (Einreichungen, Newsletter)', 'doktype' => 254, 'slug' => '/daten'], $this->root, $p['404']);
        $p['parts'] = $this->page(['title' => 'Bausteine (Störer u. a.)', 'doktype' => 254, 'slug' => '/bausteine'], $this->root, $p['data']);
        $io->text(sprintf('%d Seiten angelegt', count($p) + count($cases) + count($events)));

        $io->section('Inhalte');
        foreach ($caseData as $uid => $case) {
            $this->useCase($uid, $case);
        }
        foreach ($eventData as $uid => $e) {
            $this->event($uid, $e);
        }
        $this->eventExtras($events[0], $events[1]);
        $sticker = $this->ce($p['parts'], 'mk7_sticker', ['mk7_state' => 'mitmachen', 'mk7_form' => 'stamp', 'mk7_position' => 'top']);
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
        $this->siteWriter->writeSettings(self::SITE, ['kiosk' => [
            'pages' => [
                'cases' => $p['cases'],
                'events' => $p['events'],
                'submit' => $p['submit'],
                'submitThanks' => $p['thanks'],
                'newsletter' => $p['newsletter'],
                'contact' => $p['contact'],
                'imprint' => $p['imprint'],
                'privacy' => $p['privacy'],
                'submissionStorage' => $p['data'],
                'newsletterStorage' => $p['data'],
            ],
            'design' => ['sticker' => $sticker, 'displayFont' => is_file(GeneralUtility::getFileAbsFileName('EXT:mk7site/Resources/Public/Fonts/PPStylo-Black.woff2'))],
        ]]);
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
            'mk7_apptype' => $c['mk7_apptype'],
            'mk7_market' => $c['mk7_market'],
            'mk7_maker' => $c['mk7_maker'] ?? '',
            'mk7_org' => $c['mk7_org'],
            'mk7_org_url' => $c['mk7_org_url'] ?? '',
            'mk7_checked' => $this->ts($c['mk7_checked'] ?? '2026-12-01 00:00'),
            'mk7_tools' => $c['mk7_tools'] ?? '',
            'mk7_prompt' => $c['mk7_prompt'] ?? '',
            'mk7_license' => 'cc-by-4.0',
            'mk7_place' => $c['mk7_place'],
            'mk7_region' => $c['mk7_region'],
            'mk7_lat' => $c['mk7_lat'],
            'mk7_lng' => $c['mk7_lng'],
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
        $tbd = ($e['start'] ?? '') === '';
        $this->ce($pid, 'mk7_event', [
            'header' => $e['title'],
            'mk7_summary' => $e['summary'],
            'mk7_kind' => $e['type'],
            'mk7_start' => $tbd ? 0 : $this->ts($e['start']),
            'mk7_end' => $tbd || $e['end'] === '' ? 0 : $this->ts($e['end']),
            'mk7_date_text' => $e['date_text'] ?? '',
            'mk7_place' => $e['place'],
            'mk7_address' => $e['address'],
            'mk7_region' => $e['region'],
            'mk7_lat' => $e['lat'],
            'mk7_lng' => $e['lng'],
            'mk7_registration' => $e['registration'] ?? 1,
            'mk7_reg_note' => $e['note'],
            'mk7_reg_url' => $e['reg_url'] ?? '',
            'mk7_reg_deadline' => $tbd ? 0 : $this->ts($e['start']) - 86400 * 2,
        ], files: ['assets' => [$e['image']]]);
    }

    /** Termin-Detail nach Figma: Blöcke auf der Terminseite (Ablauf, Ort, „Dazu gehört“, FAQ) */
    private function eventExtras(int $station, int $workshop): void
    {
        $this->ce($station, 'mk7_text', ['mk7_label' => 'Worum es geht', 'header' => 'Was dich | erwartet', 'bodytext' => '<p>Ein Abend mit drei Anwendungen aus der Region, zum Anfassen und Nachfragen. Zwei, drei Sätze: Was diese Region mitbringt und was du an dem Abend siehst. (Beispieltext)</p>', 'mk7_text_cols' => 'aside']);
        $this->ce($station, 'mk7_steps', ['mk7_label' => 'Ablauf', 'header' => 'Auslage, Theke, | Büdchen', 'mk7_steps_layout' => 'rows', 'mk7_theme' => 'accent', 'mk7_pt' => 'l', 'mk7_pb' => 'l'], collections: ['mk7_steps' => [
            ['title' => 'Die Auslage', 'meta' => '18:30', 'text' => '<p>Die Macher zeigen ihre Anwendung, je zehn Minuten. (Beispieltext)</p>'],
            ['title' => 'Über die Theke', 'meta' => '19:15', 'text' => '<p>Werkstatt-Tische, je Case einer. Du fragst, sie zeigen. (Beispieltext)</p>'],
            ['title' => 'Vorm Büdchen', 'meta' => '20:15', 'text' => '<p>Austausch bei einem Getränk. (Beispieltext)</p>'],
        ]]);
        $this->ce($station, 'mk7_text', ['mk7_label' => 'Ort', 'header' => 'So kommst du hin', 'bodytext' => '<p><strong>Name des Orts, Straße, Stuttgart (folgt)</strong></p><p>Bahn und Bus, Parken, Barrierefreiheit: je ein Satz. (Beispieltext)</p>', 'mk7_text_cols' => 'aside']);
        $this->ce($station, 'mk7_event_list', ['mk7_label' => 'Dazu gehört', 'header' => 'Eine Woche später: | der Workshop', 'mk7_when' => 'upcoming', 'mk7_event_type' => 'workshop', 'mk7_event_limit' => 3, 'mk7_first_large' => 0]);
        $this->ce($station, 'mk7_accordion', ['mk7_label' => 'Gut zu wissen', 'header' => 'Kurz geklärt', 'mk7_is_faq' => 1, 'mk7_exclusive' => 1], collections: ['mk7_faq' => [
            ['title' => 'Was kostet die Teilnahme?', 'text' => '<p>Nichts. Der Abend ist kostenlos.</p>', 'open' => 1],
            ['title' => 'Für wen ist der Abend?', 'text' => '<p>Für alle aus der Kultur- und Kreativwirtschaft, die sehen wollen, wie andere KI einsetzen. (Beispieltext)</p>'],
            ['title' => 'Wird fotografiert und gefilmt?', 'text' => '<p>Ja, für den Rückblick auf der Terminseite. Sag uns vor Ort Bescheid, wenn du nicht ins Bild willst. (Beispieltext)</p>'],
            ['title' => 'An wen wende ich mich?', 'text' => '<p>Schreib uns über das Kontaktformular. (Beispieltext)</p>'],
        ]]);
    }

    private function home(array $p): void
    {
        $r = $this->root;
        $this->ce($r, 'mk7_hero', [
            'header' => 'Künstliche | Intelligenz. | Offen. Sichtbar. | *Konkret.*',
            'header_layout' => 1,
            'bodytext' => '<p>Dokumentierte KI-Anwendungen aus der Kultur- und Kreativwirtschaft Baden-Württembergs – als offene Use Cases zum Nachmachen, an Abenden in den Regionen und in Transfer-Workshops.</p>',
            'mk7_hero_mode' => 'split',
            'mk7_text_pos' => 'center-left',
            'mk7_height' => 'auto',
            'mk7_scrim' => 'none',
            'mk7_width' => 'full',
            'mk7_pt' => '0',
            'mk7_pb' => '0',
            'mk7_reveal' => '',
        ], files: ['assets' => ['hero']]);
        $this->ce($r, 'mk7_facts', ['mk7_label' => 'Das Projekt 2027', 'header' => 'Fünf Use Cases. | Eine Tour durchs Land.'], collections: ['mk7_facts' => [
            ['value' => '5', 'caption' => 'Use Cases', 'text' => 'dokumentiert, offen und nach einem Raster'],
            ['value' => '4', 'caption' => 'Anwendungstypen', 'text' => 'von generativer Produktion bis zu agentischen Systemen'],
            ['value' => '11', 'caption' => 'Teilmärkte', 'text' => 'der Kultur- und Kreativwirtschaft'],
            ['value' => '5', 'caption' => 'Stationen', 'text' => 'in den Regionen Baden-Württembergs'],
        ]]);
        $this->ce($r, 'mk7_marquee', ['header' => 'Aufdecken | Aufbereiten | Aufmachen | Übertragen', 'mk7_speed' => 40, 'mk7_width' => 'full', 'mk7_pt' => '0', 'mk7_pb' => '0', 'mk7_theme' => 'accent', 'mk7_reveal' => '']);
        $this->ce($r, 'mk7_case_list', ['mk7_label' => 'Use Cases', 'header' => 'Was andere mit | KI machen', 'bodytext' => '<p>Jeder Case folgt demselben Raster – von der Ausgangslage bis zum Prompt-Gerüst zum Kopieren. <a href="t3://page?uid=' . $p['cases'] . '" class="arrow">Alle Use Cases mit Filter und Karte</a></p>', 'mk7_show_filter' => 0, 'mk7_show_map' => 0, 'mk7_view' => 'grid', 'mk7_max_items' => 4, 'mk7_order' => 'random']);
        $this->ce($r, 'mk7_case_map', ['mk7_label' => 'Karte', 'header' => 'KI um die Ecke – | auch bei dir.', 'bodytext' => '<p>Use Cases und Stationen in ganz Baden-Württemberg.</p><p><a href="t3://page?uid=' . $p['map'] . '" class="button signal">Zur Karte</a></p>', 'mk7_layers' => 'both', 'mk7_route' => 1, 'mk7_theme' => 'accent', 'mk7_pt' => 'l', 'mk7_pb' => 'l']);
        $this->ce($r, 'mk7_event_list', ['mk7_label' => 'Nächste Events und Workshops', 'header' => 'Komm vorbei.', 'mk7_when' => 'upcoming', 'mk7_event_limit' => 3, 'mk7_first_large' => 1, 'mk7_link' => 't3://page?uid=' . $p['events'], 'mk7_link_label' => 'Alle Events', 'mk7_link2' => 't3://page?uid=' . $p['workshops'], 'mk7_link2_label' => 'Alle Workshops']);
        $this->ce($r, 'mk7_text_media', ['mk7_label' => 'Nachnutzen', 'header' => 'Kopieren. | Anpassen. | Ausprobieren.', 'bodytext' => '<p>Jeder Use Case kommt mit Leitfaden und Prompt-Gerüst. Alles ist offen und als Markdown zu haben.</p>', 'mk7_media_pos' => 'left', 'mk7_media_size' => 'half', 'mk7_ratio' => '4/3', 'mk7_valign' => 'start', 'mk7_link' => 't3://page?uid=' . $p['cases'], 'mk7_link_label' => 'Zu den Use Cases'], files: ['assets' => ['case-2']]);
        $this->ce($r, 'mk7_accordion', ['mk7_label' => 'Fragen', 'header' => 'Kurz geklärt', 'mk7_is_faq' => 1, 'mk7_exclusive' => 1], collections: ['mk7_faq' => [
            ['title' => 'Was kostet die Teilnahme?', 'text' => '<p>Nichts. Events und Workshops sind kostenlos.</p>', 'open' => 1],
            ['title' => 'Wer kann einen Use Case einreichen?', 'text' => '<p>Solo-Selbstständige, Agenturen, Studios und Unternehmen bis 250 Leute aus der Kultur- und Kreativwirtschaft in Baden-Württemberg.</p>'],
            ['title' => 'Was passiert nach der Einreichung?', 'text' => '<p>Wir melden uns per Mail, in wenigen Tagen. Mit der Einreichung wird nichts veröffentlicht.</p>'],
            ['title' => 'Darf ich die Cases nachnutzen?', 'text' => '<p>Ja. Die Texte stehen unter offener Lizenz, jeder Case ist auch als Markdown abrufbar.</p>'],
            ['title' => 'Wer steht hinter dem KI-osk?', 'text' => '<p>structureffect aus Stuttgart, gefördert vom Land Baden-Württemberg.</p>'],
        ]]);
        $this->ce($r, 'mk7_callout', ['mk7_label' => 'Mitmachen', 'header' => 'Du nutzt schon | KI? Zeig es uns.', 'bodytext' => '<p>Reich deinen Use Case ein, am Handy in unter zwei Minuten. Mit der Einreichung wird nichts veröffentlicht.</p>', 'mk7_link' => 't3://page?uid=' . $p['submit'], 'mk7_link_label' => 'Use Case einreichen', 'mk7_qr' => 0, 'mk7_theme' => 'invert', 'mk7_pt' => 'l', 'mk7_pb' => 'l']);
        $this->ce($r, 'mk7_logos', ['mk7_label' => 'Förderung', 'header' => '', 'mk7_logos_funding' => 1]);
        $this->ce($r, 'mk7_form', ['mk7_label' => 'Newsletter', 'header' => 'Neues | vom KI-osk', 'mk7_form_id' => 'Newsletter']);
    }

    private function casesPage(array $p): void
    {
        $this->ce($p['cases'], 'mk7_case_list', ['mk7_label' => 'Use Cases', 'header' => 'Alle Use Cases', 'header_layout' => 1, 'bodytext' => '<p class="lead">Filtere nach Anwendungstyp, Teilmarkt und Region – oder such nach Werkzeugen und Orten. Jede Auswahl hat eine eigene URL zum Teilen.</p>', 'mk7_show_filter' => 1, 'mk7_show_map' => 1, 'mk7_map_events' => 1, 'mk7_view' => 'grid', 'mk7_pb' => 'l']);
        $this->ce($p['cases'], 'mk7_callout', ['mk7_label' => 'Mitmachen', 'header' => 'Fehlt jemand?', 'bodytext' => '<p>Reich deinen Use Case ein, am Handy in unter zwei Minuten.</p>', 'mk7_link' => 't3://page?uid=' . $p['submit'], 'mk7_link_label' => 'Use Case einreichen', 'mk7_theme' => 'invert', 'mk7_pt' => 'l', 'mk7_pb' => 'l']);
    }

    private function eventsPage(array $p): void
    {
        $this->ce($p['events'], 'mk7_text', ['mk7_label' => 'Termine', 'header' => 'Komm vorbei.', 'header_layout' => 1, 'bodytext' => '<p class="lead">Stationen, Transfer-Workshops und Präsentationen. Neue Termine kommen per Newsletter – oder als <a href="/termine.ics">Kalender-Abo</a>.</p>', 'mk7_pb' => '0']);
        $this->ce($p['events'], 'mk7_event_list', ['header' => 'Kommende Termine', 'header_layout' => 100, 'mk7_when' => 'upcoming', 'mk7_first_large' => 1]);
        $this->ce($p['events'], 'mk7_event_list', ['mk7_label' => 'Rückblick', 'header' => 'Schon gelaufen', 'mk7_when' => 'past', 'mk7_first_large' => 0]);
        $this->ce($p['events'], 'mk7_form', ['mk7_label' => 'Newsletter', 'header' => 'Neues | vom KI-osk', 'mk7_form_id' => 'Newsletter']);

        $this->ce($p['workshops'], 'mk7_text', ['mk7_label' => 'Transfer', 'header' => 'Workshops', 'header_layout' => 1, 'bodytext' => '<p class="lead">Eine Woche nach jeder Station: einen Use Case auf das eigene Büro, Studio oder Ensemble übertragen. Kostenlos, mit Anmeldung. (Beispieltext)</p>', 'mk7_pb' => '0']);
        $this->ce($p['workshops'], 'mk7_event_list', ['header' => 'Kommende Workshops', 'header_layout' => 100, 'mk7_when' => 'upcoming', 'mk7_event_type' => 'workshop', 'mk7_first_large' => 1, 'mk7_link' => 't3://page?uid=' . $p['events'], 'mk7_link_label' => 'Alle Events']);
        $this->ce($p['workshops'], 'mk7_form', ['mk7_label' => 'Newsletter', 'header' => 'Neues | vom KI-osk', 'mk7_form_id' => 'Newsletter']);
    }

    private function mapPage(array $p): void
    {
        $this->ce($p['map'], 'mk7_case_map', ['mk7_label' => 'Baden-Württemberg', 'header' => 'Karte', 'header_layout' => 1, 'bodytext' => '<p class="lead">Alle verorteten Use Cases und Stationen. Ohne Kartenkacheln, ohne Drittanbieter.</p>', 'mk7_layers' => 'both', 'mk7_route' => 1, 'mk7_pb' => 'l']);
    }

    private function submitPage(array $p): void
    {
        $s = $p['submit'];
        $intro = $this->ce($s, 'mk7_callout', ['mk7_label' => 'Mitmachen', 'header' => 'Was liegt bei dir | in der Auslage?', 'header_layout' => 1, 'bodytext' => '<p>Zeig, womit du arbeitest. Am Handy in unter zwei Minuten. Mit der Einreichung wird nichts veröffentlicht.</p>', 'mk7_link_label' => 'Use Case einreichen', 'mk7_qr' => 0, 'mk7_theme' => 'invert', 'mk7_width' => 'full', 'mk7_pt' => 'l', 'mk7_pb' => 'l']);
        $this->ce($s, 'mk7_cards', ['header' => '', 'mk7_card_cols' => 3, 'mk7_variant' => 'lined'], collections: ['mk7_cards' => [
            ['title' => 'Wen wir suchen', 'text' => 'Solo-Selbstständige, Agenturen, Studios und Unternehmen bis 250 Leute aus der Kultur- und Kreativwirtschaft in Baden-Württemberg. (Beispieltext)'],
            ['title' => 'Worauf wir schauen', 'text' => 'Die Anwendung läuft im Alltag. Und andere können sie übertragen. (Beispieltext)'],
            ['title' => 'Nicht dabei', 'text' => 'Studierendenprojekte und Ideen, die noch nicht im Einsatz sind. (Beispieltext)'],
        ]]);
        $this->ce($s, 'mk7_steps', ['mk7_label' => 'Was danach passiert', 'header' => 'Vier Schritte', 'mk7_steps_layout' => 'columns', 'mk7_theme' => 'muted', 'mk7_pt' => 'l', 'mk7_pb' => 'l'], collections: ['mk7_steps' => [
            ['title' => 'Wir melden uns', 'text' => '<p>Per Mail, in wenigen Tagen.</p>'],
            ['title' => 'Wir sprechen', 'text' => '<p>Eine halbe Stunde, du zeigst deine Anwendung.</p>'],
            ['title' => 'Du kommst auf die Landkarte', 'text' => '<p>Nur mit deiner Zustimmung.</p>'],
            ['title' => 'Vielleicht wirst du Use Case', 'text' => '<p>Einer von fünf. Dann zeigst du ihn an einer Station.</p>'],
        ]]);
        $form = $this->ce($s, 'mk7_form', ['mk7_label' => 'Einreichen', 'header' => 'Dein Case | in zwei | Minuten', 'bodytext' => '<p>Sechs Felder. Du kannst auch diktieren.</p><p><small>Christian Vögtlin meldet sich bei dir. (Foto und ein Satz folgen)</small></p>', 'mk7_form_id' => 'CaseEinreichung', 'mk7_pb' => 'l']);
        $this->update('tt_content', $intro, ['mk7_link' => 't3://page?uid=' . $s . '#c' . $form]);

        $this->ce($p['thanks'], 'mk7_text', ['mk7_label' => 'Danke', 'header' => 'Dein Case ist bei uns.', 'header_layout' => 1, 'bodytext' => '<p class="lead">Wir melden uns per Mail. Veröffentlicht wird nichts ohne deine Zustimmung. (Beispieltext)</p><p><small>Du kennst jemanden? Schick ihm diesen Link: <a href="t3://page?uid=' . $s . '">kiosk-bw.de/einreichen</a></small></p>', 'mk7_link' => 't3://page?uid=' . $p['newsletter'], 'mk7_link_label' => 'Newsletter abonnieren', 'mk7_link2' => 't3://page?uid=' . $p['cases'], 'mk7_link2_label' => 'Use Cases ansehen', 'mk7_pt' => 'l', 'mk7_pb' => 'l']);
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
        $this->ce($a, 'mk7_hero', ['mk7_label' => 'Über den KI-osk', 'header' => 'Künstliche | Intelligenz. | Offen. Sichtbar. | *Konkret.*', 'header_layout' => 1, 'bodytext' => '<p>KI-osk BW zeigt, womit die Kultur- und Kreativwirtschaft in Baden-Württemberg schon arbeitet. Zum Nachnutzen und Übertragen. (Beispieltext)</p>', 'mk7_hero_mode' => 'type', 'mk7_text_pos' => 'center-left', 'mk7_height' => 'auto', 'mk7_scrim' => 'none', 'mk7_width' => 'full', 'mk7_pt' => 'm', 'mk7_pb' => 'm', 'mk7_reveal' => '']);
        $this->ce($a, 'mk7_text', ['mk7_label' => 'Warum', 'header' => 'Die guten Fälle | gibt es schon', 'bodytext' => '<p>Sie sind unsichtbar, nicht dokumentiert und nicht übertragbar. Rund zwei Drittel der Branche sind Kleinstunternehmen. Allein schafft das keiner. (Beispieltext, Zahl nur mit Quelle Standortstudie 2025)</p>', 'mk7_text_cols' => 'aside']);
        $this->ce($a, 'mk7_steps', ['mk7_label' => 'Wie', 'header' => 'Aufdecken, aufbereiten, | aufmachen, übertragen', 'mk7_steps_layout' => 'columns', 'mk7_theme' => 'muted', 'mk7_pt' => 'l', 'mk7_pb' => 'l'], collections: ['mk7_steps' => [
            ['title' => 'Aufdecken', 'text' => '<p>Scouting und Call für Use Cases.</p>'],
            ['title' => 'Aufbereiten', 'text' => '<p>Jeder Case nach demselben Raster.</p>'],
            ['title' => 'Aufmachen', 'text' => '<p>Abende in den Regionen.</p>'],
            ['title' => 'Übertragen', 'text' => '<p>Workshops eine Woche später.</p>'],
        ]]);
        $this->ce($a, 'mk7_facts', ['mk7_label' => 'Was rauskommt', 'header' => 'Offen für alle'], collections: ['mk7_facts' => [
            ['value' => '5', 'caption' => 'Use Cases', 'text' => 'ausführlich dokumentiert'],
            ['value' => '15', 'caption' => 'Anwendungen', 'text' => 'auf der Landkarte'],
            ['value' => '5', 'caption' => 'Stationen', 'text' => 'in den Regionen'],
            ['value' => '4', 'caption' => 'Transfer-Workshops', 'text' => 'je eine Woche nach der Station'],
        ]]);
        $this->ce($a, 'mk7_cards', ['mk7_label' => 'Wie wir auswählen', 'header' => 'Vier Anwendungstypen, | sieben Kriterien', 'bodytext' => '<p>Höchstens zwei Cases je Teilmarkt. Studierendenprojekte sind nicht dabei. Die sieben Kriterien folgen in einfacher Sprache. (Beispieltext)</p>', 'mk7_card_cols' => 4, 'mk7_variant' => 'lined'], collections: ['mk7_cards' => [
            ['title' => 'Generative Produktion', 'text' => 'Bilder, Texte, Ton und Film entstehen mit KI.'],
            ['title' => 'Prozess- und Workflow-KI', 'text' => 'KI nimmt Arbeitsschritte ab.'],
            ['title' => 'Eigene Werkzeuge', 'text' => 'Selbst gebaut, für den eigenen Bedarf.'],
            ['title' => 'Agentische Systeme', 'text' => 'KI erledigt Aufgaben in mehreren Schritten.'],
        ]]);
        $this->ce($a, 'mk7_quote', ['bodytext' => 'Ein Kiosk ist da, wo die Leute sind. Was über die Theke geht, nimmt man mit.', 'mk7_author' => 'KI um die Ecke', 'mk7_role' => '', 'mk7_theme' => 'accent', 'mk7_pt' => 'l', 'mk7_pb' => 'l']);
        $this->ce($a, 'mk7_raster_scrolly', ['mk7_label' => 'Wer dahinter steht', 'header' => 'Christian Vögtlin', 'bodytext' => '<p>Gründer von structureffect, Stuttgart. Drei Sätze folgen. (Platzhalter)</p><p><small>Die Marke bleibt bei structureffect, damit der KI-osk nach 2027 weiterläuft.</small></p>', 'mk7_ground' => 'aqua', 'mk7_media_pos' => 'right', 'mk7_exit' => 'grow', 'mk7_pt' => 'l', 'mk7_pb' => 'l', 'mk7_reveal' => ''], files: ['assets' => ['raster-portrait']]);
        $this->ce($a, 'mk7_text', ['mk7_label' => 'Offen', 'header' => 'Offen heißt offen', 'bodytext' => '<p>Texte unter CC BY 4.0 (Annahme). Quellcode unter GPL-2.0-or-later. Jede Seite gibt es auch als Markdown, dazu <a href="/llms.txt">llms.txt</a>, <a href="/cases.json">cases.json</a> und ein <a href="/termine.ics">Kalender-Abo</a>.</p>', 'mk7_text_cols' => 'aside']);
        $this->ce($a, 'mk7_text', ['mk7_label' => 'Kontakt', 'header' => 'Schreib uns', 'bodytext' => '<p><strong>E-Mail-Adresse folgt</strong></p>', 'mk7_link' => 't3://page?uid=' . $p['contact'], 'mk7_link_label' => 'Zum Kontaktformular', 'mk7_pb' => 'l']);
    }

    private function simple(array $p): void
    {
        $this->ce($p['newsletter'], 'mk7_form', ['mk7_label' => 'Newsletter', 'header' => 'Neues | vom KI-osk', 'header_layout' => 1, 'bodytext' => '<p class="lead">Neue Use Cases, nächste Stationen, freie Workshop-Plätze – etwa einmal im Monat. Mit Double-Opt-in, jederzeit abbestellbar.</p>', 'mk7_form_id' => 'Newsletter', 'mk7_pb' => 'l']);
        $this->ce($p['contact'], 'mk7_form', ['mk7_label' => 'Kontakt', 'header' => 'Schreib uns.', 'header_layout' => 1, 'bodytext' => '<p class="lead">Fragen zum Projekt, zu den Stationen oder zu einem Use Case?</p><p>structureffect · Stuttgart<br>E-Mail-Adresse folgt</p>', 'mk7_form_id' => 'Kontakt', 'mk7_pb' => 'l']);
        $this->ce($p['imprint'], 'mk7_text', ['mk7_label' => 'Rechtliches', 'header' => 'Impressum', 'header_layout' => 1, 'bodytext' => '<p><strong>Platzhalter – Text wird von structureffect geliefert.</strong></p><h2>Angaben gemäß § 5 DDG</h2><p>structureffect<br>[Name]<br>[Straße Nr.]<br>[PLZ] Stuttgart</p><h2>Kontakt</h2><p>E-Mail folgt</p><h2>Förderung</h2><p>Gefördert durch das Ministerium für Wirtschaft, Handwerk und Tourismus Baden-Württemberg.</p><h2>Lizenz der Inhalte</h2><p>Die Use-Case-Dokumentationen stehen, soweit nicht anders angegeben, unter CC BY 4.0.</p>', 'mk7_text_cols' => 'aside', 'mk7_pb' => 'l']);
        $this->ce($p['privacy'], 'mk7_text', ['mk7_label' => 'Rechtliches', 'header' => 'Datenschutz', 'header_layout' => 1, 'bodytext' => '<p><strong>Platzhalter – Text wird von structureffect bzw. Datenschutzberatung geliefert.</strong> Technische Eckdaten für die Erstellung:</p><ul><li>Hosting in Deutschland/EU, Auftragsverarbeitungsvertrag.</li><li>Keine externen CDNs: Schriften, Skripte und Karte werden lokal ausgeliefert.</li><li>Karte als eigenes SVG – keine Kartenkacheln von Drittanbietern.</li><li>Web-Analyse mit selbst gehostetem Matomo, cookielos.</li><li>YouTube/Vimeo erst nach Klick (Zwei-Klick-Lösung, youtube-nocookie).</li><li>Formulare: Einreichung, Kontakt, Newsletter (Double-Opt-in) – Speicherung im CMS. Die Anmeldung zu Events läuft über einen externen Dienst (eigene Datenschutzhinweise).</li><li>Suche und „Frag KI-OSK“: laufen vollständig auf dem eigenen Server, ohne KI-Modell und ohne Drittanbieter; die Frage wird nicht gespeichert.</li><li>Vorlesen: Sprachsynthese des Geräts, lokal.</li></ul>', 'mk7_text_cols' => 'aside', 'mk7_pb' => 'l']);
        $this->ce($p['404'], 'mk7_callout', ['mk7_label' => '404', 'header' => 'Hier ist zu.', 'header_layout' => 1, 'bodytext' => '<p>Die Seite gibt es nicht (mehr). Drück <kbd>/</kbd> zum Suchen – oder schau bei den Use Cases vorbei.</p>', 'mk7_link' => 't3://page?uid=' . $p['cases'], 'mk7_link_label' => 'Zu den Use Cases', 'mk7_link2' => 't3://page?uid=' . $this->root, 'mk7_link2_label' => 'Startseite', 'mk7_qr' => 0, 'mk7_theme' => 'invert', 'mk7_width' => 'full', 'mk7_pt' => 'l', 'mk7_pb' => 'l']);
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
                    'alternative' => match (true) {
                        str_starts_with($name, 'logo') => '',
                        $name === 'raster-portrait' => 'Porträt von Christian Vögtlin als Punktraster',
                        default => 'Abstraktes Schwarz-Weiß-Motiv (Platzhalterbild)'
                    },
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
                    $magick,
                    $w,
                    $h,
                    $seed,
                    2 + $seed % 5,
                    4 + $seed % 4,
                    35 + $seed % 30,
                    95 + $seed % 15,
                    escapeshellarg($file)
                );
                exec($cmd, $out, $code);
                if ($code !== 0) {
                    $io->warning('ImageMagick: ' . implode(' ', $out));
                }
            }
        }
        // Raster-Porträt (Prototyp von Christian, KIOS-11) für den Raster-Scrolly
        copy(__DIR__ . '/../../Resources/Private/Demo/raster-portrait.svg', $dir . 'raster-portrait.svg');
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
