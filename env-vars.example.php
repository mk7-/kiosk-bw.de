<?php

// Vorlage: als env-vars.php ins Projekt-Root kopieren und ausfüllen. env-vars.php kommt nie ins Repository.
// config/system/additional.php liest die Datei ein und legt sie über TYPO3_CONF_VARS (auch über
// config/system/settings.php, die TYPO3 je Server selbst schreibt und die ebenfalls nicht im Repository liegt).

return [
    'DB' => [
        'Connections' => [
            'Default' => [
                'dbname' => '',
                'host' => 'localhost',
                'password' => '',
                'port' => 3306,
                'user' => '',
            ],
        ],
    ],
    'BE' => [
        // Hash wie vom Install Tool erzeugt
        'installToolPassword' => '',
    ],
    'SYS' => [
        // 96 Zeichen hex, je Installation eigener Schlüssel
        'encryptionKey' => '',
    ],
    'EXTCONF' => [
        'mk7site' => [
            // rapidmail API-Benutzer (Newsletter-Anmeldung, Site-Setting kiosk.newsletter.mode = rapidmail)
            'rapidmail' => [
                'user' => '',
                'password' => '',
            ],
        ],
    ],
];
