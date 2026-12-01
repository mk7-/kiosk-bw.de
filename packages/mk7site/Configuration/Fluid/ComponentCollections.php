<?php

declare(strict_types=1);

// Fluid-Komponenten: <k:picture …/>, <k:button …/>, <k:icon …/> …
// Datei: Resources/Private/Components/{Name}.fluid.html
return [
    'Mk7\\Mk7site\\Components' => [
        'templatePaths' => [
            10 => 'EXT:mk7site/Resources/Private/Components',
        ],
        'templateNamePattern' => '{path}/{name}',
        'additionalArgumentsAllowed' => true,
    ],
];
