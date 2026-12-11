<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider;

return [
    // Hauptbereich „MK7 Toolbox“ – identisch zu den übrigen MK7-Extensions
    'mk7-main' => ['provider' => SvgIconProvider::class, 'source' => 'EXT:mk7site/Resources/Public/Icons/mk7-main.svg'],
    'mk7site-module-settings' => ['provider' => SvgIconProvider::class, 'source' => 'EXT:mk7site/Resources/Public/Icons/module-settings.svg'],
    'mk7site-record-registration' => ['provider' => SvgIconProvider::class, 'source' => 'EXT:mk7site/Resources/Public/Icons/record-registration.svg'],
    'mk7site-record-submission' => ['provider' => SvgIconProvider::class, 'source' => 'EXT:mk7site/Resources/Public/Icons/record-submission.svg'],
    'mk7site-record-newsletter' => ['provider' => SvgIconProvider::class, 'source' => 'EXT:mk7site/Resources/Public/Icons/record-newsletter.svg'],
];
