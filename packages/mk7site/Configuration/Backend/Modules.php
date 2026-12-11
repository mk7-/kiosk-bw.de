<?php

declare(strict_types=1);

use Mk7\Mk7site\Controller\SiteSettingsModuleController;

/**
 * „MK7 Toolbox > Website-Einstellungen“: redaktionelle Site-Settings (Marke, Kontakt & Fuß, E-Mail,
 * KI-Funktionen, Vorschau-Schutz) für Redakteur:innen. Freigabe je Benutzergruppe unter „Module“.
 */
return [
    // Hauptbereich "MK7 Toolbox" – in jeder MK7-Extension mit Backend-Modul identisch halten
    // (TYPO3 merged die Definitionen, die zuletzt geladene gewinnt).
    'mk7' => [
        'position' => ['after' => 'content'],
        'labels' => ['title' => 'MK7 Toolbox'],
        'iconIdentifier' => 'mk7-main',
    ],
    'mk7site_settings' => [
        'parent' => 'mk7',
        'position' => ['before' => '*'],
        'access' => 'user',
        'workspaces' => 'live',
        'path' => '/module/mk7/website-settings',
        'iconIdentifier' => 'mk7site-module-settings',
        'labels' => [
            'title' => 'Website-Einstellungen',
            'description' => 'Texte, Kontaktdaten, Fuß, Formular-E-Mails und Vorschau-Schutz der Website pflegen',
            'shortDescription' => 'Texte, Kontakt, Fuß und Vorschau-Schutz',
        ],
        'routes' => [
            '_default' => [
                'target' => SiteSettingsModuleController::class . '::editAction',
            ],
            'save' => [
                'target' => SiteSettingsModuleController::class . '::saveAction',
                'methods' => ['POST'],
            ],
        ],
    ],
];
