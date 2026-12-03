<?php

declare(strict_types=1);

return [
    'ctrl' => [
        'title' => 'Case-Einreichung',
        'label' => 'name',
        'label_alt' => 'organisation,place,status',
        'label_alt_force' => true,
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'delete' => 'deleted',
        'default_sortby' => 'crdate DESC',
        'enablecolumns' => ['disabled' => 'hidden'],
        'iconfile' => 'EXT:mk7site/Resources/Public/Icons/record-submission.svg',
        'searchFields' => 'title,name,email,organisation,place,description,link',
    ],
    'columns' => [
        'title' => ['label' => 'Titel (alte Einreichungen)', 'config' => ['type' => 'input', 'size' => 60, 'readOnly' => true]],
        'name' => ['label' => 'Name', 'config' => ['type' => 'input']],
        'email' => ['label' => 'E-Mail', 'config' => ['type' => 'email']],
        'organisation' => ['label' => 'Organisation oder „solo“', 'config' => ['type' => 'input']],
        'place' => ['label' => 'Ort', 'config' => ['type' => 'input']],
        'market' => ['label' => 'Teilmarkt', 'config' => ['type' => 'input']],
        'link' => ['label' => 'Link', 'config' => ['type' => 'link', 'allowedTypes' => ['url']]],
        'crdate' => ['label' => 'Eingegangen am', 'config' => ['type' => 'datetime', 'readOnly' => true]],
        'channel' => ['label' => 'Eingang', 'config' => ['type' => 'input', 'readOnly' => true]],
        'region' => ['label' => 'Region', 'config' => ['type' => 'input']],
        'description' => ['label' => 'Was macht die KI-Anwendung?', 'config' => ['type' => 'text', 'rows' => 10]],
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
        '0' => ['showitem' => 'status, hidden, --palette--;;person, market, description, link, attachment, --palette--;;origin, --div--;Intern, note, title, region, payload'],
    ],
    'palettes' => [
        'person' => ['showitem' => 'name, email, --linebreak--, organisation, place'],
        'origin' => ['label' => 'Herkunft', 'showitem' => 'crdate, source, channel'],
    ],
];
