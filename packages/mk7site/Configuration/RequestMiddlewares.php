<?php

declare(strict_types=1);

return [
    'frontend' => [
        // Nach der Site-Auflösung, vor der Seiten-Auflösung:
        // llms.txt, *.md, Accept: text/markdown, /api/*, feed.xml, *.ics, opensearch, manifest
        'mk7site/agent-endpoints' => [
            'target' => \Mk7\Mk7site\Middleware\AgentEndpoints::class,
            'after' => ['typo3/cms-frontend/site'],
            'before' => ['typo3/cms-frontend/page-resolver', 'typo3/cms-frontend/base-redirect-resolver'],
        ],
    ],
];
