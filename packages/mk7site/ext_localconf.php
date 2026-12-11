<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Cache\Frontend\VariableFrontend;

defined('TYPO3') or die();

(static function (): void {
    // TypoScript, TSconfig, Route-Enhancer und Settings kommen ausschließlich über
    // das Site Set (Configuration/Sets/Site). Content Blocks werden automatisch
    // geladen (mk7site/content-blocks-bundle), Form-YAML per Auto-Discovery.

    // RTE-Preset (CKEditor 5) — schlank, semantisch, ohne Inline-Styles
    $GLOBALS['TYPO3_CONF_VARS']['RTE']['Presets']['default'] = 'EXT:mk7site/Configuration/RTE/Default.yaml';

    // Bildverarbeitung: alles, was skaliert/beschnitten wird, landet als WebP
    $GLOBALS['TYPO3_CONF_VARS']['GFX']['imageFileConversionFormats'] = [
        'jpg' => 'webp',
        'jpeg' => 'webp',
        'png' => 'webp',
        'gif' => 'webp',
        'webp' => 'webp',
        'svg' => 'svg',
        'default' => 'webp',
    ];
    $GLOBALS['TYPO3_CONF_VARS']['GFX']['jpg_quality'] = 82;

    // Cache für Suchindex, Markdown und Agent-Endpunkte — wird mit den Seiten-Caches geleert
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['mk7site'] ??= [
        'frontend' => VariableFrontend::class,
        'backend' => \TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend::class,
        'groups' => ['pages'],
        'options' => ['defaultLifetime' => 86400],
    ];

    // Quellparameter (QR-Codes) und Filter dürfen ohne cHash kommen
    $GLOBALS['TYPO3_CONF_VARS']['FE']['cacheHash']['excludedParameters'] = array_merge(
        $GLOBALS['TYPO3_CONF_VARS']['FE']['cacheHash']['excludedParameters'] ?? [],
        ['von', 'quelle', 'src', 'utm_source', 'utm_medium', 'utm_campaign', 'typ', 'markt', 'region', 'q']
    );

    // Suchindex/Markdown-Cache leeren, sobald Redaktion Seiten oder Inhalte speichert
    $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['clearCachePostProc']['mk7site']
        = \Mk7\Mk7site\Service\CacheFlusher::class . '->flush';

    // Seiten-IDs im Seitenbaum für alle Redakteur:innen
    $GLOBALS['TYPO3_CONF_VARS']['BE']['defaultUserTSconfig'] =
        ($GLOBALS['TYPO3_CONF_VARS']['BE']['defaultUserTSconfig'] ?? '') . "\noptions.pageTree.showPageIdWithTitle = 1\n";

    // Backend-Feinschliff
    $GLOBALS['TYPO3_CONF_VARS']['BE']['stylesheets']['mk7site'] = 'EXT:mk7site/Resources/Public/Css/backend.css';

    // Newsletter (rapidmail): jede Anmeldung samt API-Antwort in eine eigene Logdatei
    // (var/log/typo3_newsletter_*.log), Fehler zusätzlich ins Backend-Modul „Protokoll“
    $GLOBALS['TYPO3_CONF_VARS']['LOG']['Mk7']['Mk7site']['Service']['NewsletterService']['writerConfiguration'] = [
        \Psr\Log\LogLevel::INFO => [
            \TYPO3\CMS\Core\Log\Writer\FileWriter::class => ['logFileInfix' => 'newsletter'],
        ],
        \Psr\Log\LogLevel::ERROR => [
            \TYPO3\CMS\Core\Log\Writer\DatabaseWriter::class => [],
        ],
    ];
})();
