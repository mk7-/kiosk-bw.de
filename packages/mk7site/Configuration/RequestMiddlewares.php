<?php

declare(strict_types=1);

return [
    'frontend' => [
        // Vorschau-Schutz (Site-Setting kiosk.preview.*): vor allem anderen, aber nach dem Backend-Login
        'mk7site/preview-gate' => [
            'target' => \Mk7\Mk7site\Middleware\PreviewGate::class,
            'after' => ['typo3/cms-frontend/site', 'typo3/cms-frontend/backend-user-authentication'],
            'before' => ['mk7site/agent-endpoints', 'typo3/cms-frontend/page-resolver', 'typo3/cms-frontend/base-redirect-resolver'],
        ],
        // Nach der Site-Auflösung, vor der Seiten-Auflösung:
        // llms.txt, *.md, Accept: text/markdown, /api/*, feed.xml, *.ics, opensearch, manifest
        'mk7site/agent-endpoints' => [
            'target' => \Mk7\Mk7site\Middleware\AgentEndpoints::class,
            'after' => ['typo3/cms-frontend/site'],
            'before' => ['typo3/cms-frontend/page-resolver', 'typo3/cms-frontend/base-redirect-resolver'],
        ],
    ],
];
