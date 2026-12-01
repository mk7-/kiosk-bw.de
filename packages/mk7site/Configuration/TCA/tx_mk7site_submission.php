<?php

declare(strict_types=1);

return [
    'ctrl' => [
        'title' => 'Case-Einreichung',
        'label' => 'title',
        'label_alt' => 'name,status',
        'label_alt_force' => true,
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'delete' => 'deleted',
        'default_sortby' => 'crdate DESC',
        'enablecolumns' => ['disabled' => 'hidden'],
        'iconfile' => 'EXT:mk7site/Resources/Public/Icons/record-submission.svg',
        'searchFields' => 'title,name,email,organisation,description',
    ],
    'columns' => [
        'title' => ['label' => 'Titel des Use Case', 'config' => ['type' => 'input', 'size' => 60]],
        'name' => ['label' => 'Name', 'config' => ['type' => 'input']],
        'email' => ['label' => 'E-Mail', 'config' => ['type' => 'email']],
        'organisation' => ['label' => 'Organisation', 'config' => ['type' => 'input']],
        'market' => ['label' => 'Teilmarkt', 'config' => ['type' => 'input']],
        'region' => ['label' => 'Region', 'config' => ['type' => 'input']],
        'description' => ['label' => 'Beschreibung', 'config' => ['type' => 'text', 'rows' => 10]],
        'attachment' => ['label' => 'Anhang', 'config' => ['type' => 'file', 'maxitems' => 3]],
        'source' => ['label' => 'Quelle (QR-Code / Station)', 'config' => ['type' => 'input', 'readOnly' => true]],
        'status' => [
            'label' => 'Status',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [
                    ['label' => 'Neu', 'value' => 'neu'],
                    ['label' => 'In Prüfung', 'value' => 'pruefung'],
                    ['label' => 'Als Use Case übernommen', 'value' => 'uebernommen'],
                    ['label' => 'Abgelehnt', 'value' => 'abgelehnt'],
                ],
                'default' => 'neu',
            ],
        ],
        'note' => ['label' => 'Interne Notiz', 'config' => ['type' => 'text', 'rows' => 3]],
        'payload' => ['label' => 'Alle Formulardaten (JSON)', 'config' => ['type' => 'text', 'rows' => 4, 'readOnly' => true]],
    ],
    'types' => [
        '0' => ['showitem' => 'status, hidden, title, --palette--;;person, market, region, description, attachment, source, --div--;Intern, note, payload'],
    ],
    'palettes' => [
        'person' => ['showitem' => 'name, email, --linebreak--, organisation'],
    ],
];
