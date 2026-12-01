<?php

declare(strict_types=1);

return [
    'ctrl' => [
        'title' => 'Newsletter-Anmeldung',
        'label' => 'email',
        'label_alt' => 'name',
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'delete' => 'deleted',
        'default_sortby' => 'crdate DESC',
        'iconfile' => 'EXT:mk7site/Resources/Public/Icons/record-newsletter.svg',
        'searchFields' => 'email,name',
    ],
    'columns' => [
        'email' => ['label' => 'E-Mail', 'config' => ['type' => 'email']],
        'name' => ['label' => 'Name', 'config' => ['type' => 'input']],
        'confirmed' => ['label' => 'Bestätigt (Double-Opt-in)', 'config' => ['type' => 'check', 'renderType' => 'checkboxToggle']],
        'confirmed_at' => ['label' => 'Bestätigt am', 'config' => ['type' => 'datetime', 'readOnly' => true]],
        'forwarded' => ['label' => 'An Versandlösung übergeben', 'config' => ['type' => 'check', 'renderType' => 'checkboxToggle', 'readOnly' => true]],
        'source' => ['label' => 'Quelle', 'config' => ['type' => 'input', 'readOnly' => true]],
        'token' => ['label' => 'Token', 'config' => ['type' => 'input', 'readOnly' => true]],
    ],
    'types' => [
        '0' => ['showitem' => 'email, name, confirmed, confirmed_at, forwarded, source, token'],
    ],
];
