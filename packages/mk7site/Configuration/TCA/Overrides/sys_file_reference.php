<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

// ---------------------------------------------------------------------
// Video-Erweiterung für jede Datei-Referenz (Content Blocks, Seiten, …):
//  • Poster-Bild (Standbild vor dem Abspielen, auch für YouTube/Vimeo-Platzhalter)
//  • Darstellung: Player mit Steuerung oder Ambient (stumm, Schleife, Autoplay)
// ---------------------------------------------------------------------
ExtensionManagementUtility::addTCAcolumns('sys_file_reference', [
    'tx_mk7site_poster' => [
        'label' => 'Poster-Bild (Video)',
        'description' => 'Wird vor dem Abspielen angezeigt und als Vorschaubild für Suche, Social Media und JSON-LD genutzt.',
        'config' => [
            'type' => 'file',
            'maxitems' => 1,
            'allowed' => 'common-image-types',
        ],
    ],
    'tx_mk7site_video_mode' => [
        'label' => 'Video-Darstellung',
        'config' => [
            'type' => 'select',
            'renderType' => 'selectSingle',
            'items' => [
                ['label' => 'Player mit Steuerung', 'value' => 'player'],
                ['label' => 'Ambient: stumm, Schleife, startet im Sichtbereich', 'value' => 'ambient'],
            ],
            'default' => 'player',
        ],
    ],
]);

$GLOBALS['TCA']['sys_file_reference']['palettes']['mk7siteVideo'] = [
    'label' => 'Video',
    'showitem' => 'tx_mk7site_video_mode, --linebreak--, tx_mk7site_poster',
];

foreach ([\TYPO3\CMS\Core\Resource\FileType::VIDEO->value] as $fileType) {
    if (isset($GLOBALS['TCA']['sys_file_reference']['types'][$fileType]['showitem'])) {
        $GLOBALS['TCA']['sys_file_reference']['types'][$fileType]['showitem'] .= ',--palette--;;mk7siteVideo';
    }
}
