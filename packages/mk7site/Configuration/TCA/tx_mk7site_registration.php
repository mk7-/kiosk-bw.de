<?php

declare(strict_types=1);

$ro = static fn(string $label, array $config = ['type' => 'input', 'size' => 40]): array => ['label' => $label, 'config' => $config];

return [
    'ctrl' => [
        'title' => 'Anmeldung',
        'label' => 'last_name',
        'label_alt' => 'first_name,email',
        'label_alt_force' => true,
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'delete' => 'deleted',
        'default_sortby' => 'crdate DESC',
        'enablecolumns' => ['disabled' => 'hidden'],
        'iconfile' => 'EXT:mk7site/Resources/Public/Icons/record-registration.svg',
        'searchFields' => 'first_name,last_name,email,organisation',
        'security' => ['ignorePageTypeRestriction' => true],
    ],
    'columns' => [
        'event_title' => $ro('Termin', ['type' => 'input', 'size' => 50, 'readOnly' => true]),
        'event_start' => $ro('Beginn', ['type' => 'datetime', 'readOnly' => true]),
        'first_name' => $ro('Vorname'),
        'last_name' => $ro('Nachname'),
        'email' => $ro('E-Mail', ['type' => 'email']),
        'organisation' => $ro('Organisation'),
        'market' => $ro('Teilmarkt'),
        'message' => $ro('Nachricht', ['type' => 'text', 'rows' => 3]),
        'newsletter' => $ro('Newsletter gewünscht', ['type' => 'check', 'renderType' => 'checkboxToggle']),
        'source' => $ro('Quelle (QR/Kampagne)', ['type' => 'input', 'readOnly' => true]),
        'payload' => $ro('Alle Formulardaten (JSON)', ['type' => 'text', 'rows' => 4, 'readOnly' => true]),
    ],
    'types' => [
        '0' => ['showitem' => 'hidden, event_title, event_start, --palette--;;person, organisation, market, message, newsletter, source, payload'],
    ],
    'palettes' => [
        'person' => ['showitem' => 'first_name, last_name, --linebreak--, email'],
    ],
];
