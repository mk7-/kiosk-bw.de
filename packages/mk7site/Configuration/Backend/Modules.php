<?php

declare(strict_types=1);

use Mk7\Mk7site\Controller\SiteSettingsModuleController;

/**
 * „Website > Website-Einstellungen“: redaktionelle Site-Settings (Marke, Kontakt & Fuß, E-Mail,
 * KI-Funktionen, Vorschau-Schutz) für Redakteur:innen. Freigabe je Benutzergruppe unter „Module“.
 */
return [
    'mk7site_settings' => [
        'parent' => 'site',
        'position' => ['after' => 'site_configuration'],
        'access' => 'user',
        'workspaces' => 'live',
        'path' => '/module/site/website-settings',
        'iconIdentifier' => 'actions-cog',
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
