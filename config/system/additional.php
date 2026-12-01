<?php

// Lokale Entwicklung (DDEV) — auf Produktion durch eigene Werte ersetzen
if (getenv('IS_DDEV_PROJECT') === 'true') {
    $GLOBALS['TYPO3_CONF_VARS'] = array_replace_recursive($GLOBALS['TYPO3_CONF_VARS'], [
        'BE' => ['debug' => true],
        'FE' => ['debug' => true],
        'SYS' => [
            'devIPmask' => '*',
            'displayErrors' => 1,
            'trustedHostsPattern' => '(.*\\.)?kiosk-bw\\.ddev\\.site',
            'exceptionalErrors' => E_ALL & ~(E_DEPRECATED | E_USER_DEPRECATED | E_NOTICE | E_WARNING),
        ],
        'MAIL' => [
            'transport' => 'smtp',
            'transport_smtp_server' => 'localhost:1025',
            'defaultMailFromAddress' => 'noreply@kiosk-bw.ddev.site',
            'defaultMailFromName' => 'KI-OSK BW (DDEV)',
        ],
        'GFX' => [
            'processor' => 'ImageMagick',
            'processor_path' => '/usr/bin/',
        ],
    ]);
}
