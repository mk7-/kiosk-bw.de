<?php

// Zugangsdaten und Schlüssel aus env-vars.php im Projekt-Root (nicht im Repository, Vorlage env-vars.example.php)
$envVars = dirname(__DIR__, 2) . '/env-vars.php';
if (is_file($envVars)) {
    $GLOBALS['TYPO3_CONF_VARS'] = array_replace_recursive($GLOBALS['TYPO3_CONF_VARS'], (array)require $envVars);
}
unset($envVars);

// Lokale Entwicklung (DDEV) — auf Produktion durch eigene Werte ersetzen
if (getenv('IS_DDEV_PROJECT') === 'true') {
    $GLOBALS['TYPO3_CONF_VARS'] = array_replace_recursive($GLOBALS['TYPO3_CONF_VARS'], [
        // DDEV-Datenbank — settings.php enthält die Live-Zugangsdaten
        'DB' => [
            'Connections' => [
                'Default' => [
                    'dbname' => 'db',
                    'driver' => 'mysqli',
                    'host' => 'db',
                    'password' => 'db',
                    'port' => 3306,
                    'user' => 'db',
                ],
            ],
        ],
        'BE' => ['debug' => true],
        'FE' => ['debug' => true],
        'SYS' => [
            'devIPmask' => '*',
            'displayErrors' => 1,
            // DDEV-Hosts plus beliebige ngrok-Tunnel (*.ngrok-free.app)
            'trustedHostsPattern' => '(?:(.*\\.)?kiosk-bw\\.ddev\\.site|[a-z0-9-]+\\.ngrok-free\\.app)',
            'exceptionalErrors' => E_ALL & ~(E_DEPRECATED | E_USER_DEPRECATED | E_NOTICE | E_WARNING),
        ],
        'MAIL' => [
            'transport' => 'smtp',
            'transport_smtp_server' => 'localhost:1025',
            'defaultMailFromAddress' => 'noreply@kiosk-bw.ddev.site',
            'defaultMailFromName' => 'KI-osk BW (DDEV)',
        ],
        'GFX' => [
            'processor' => 'ImageMagick',
            'processor_path' => '/usr/bin/',
        ],
    ]);
}
