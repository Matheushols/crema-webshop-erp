<?php

declare(strict_types=1);

// Fictional company. House Espresso starts at zero: the first roast fills the shelf.
return [
    'partners' => [
        '10100001' => 'Webshop consumers',
    ],
    'products' => [
        // number, type, unit, net weight in kg, description
        ['GRN-BRA-01', 'ROH', 'KG', '1', 'Green coffee, Brazil'],
        ['GRN-ETH-01', 'ROH', 'KG', '1', 'Green coffee, Ethiopia'],
        ['ESP-HOUSE-250', 'FERT', 'EA', '0.25', 'House Espresso, 250 g bag'],
        ['FIL-ETHIO-1000', 'FERT', 'EA', '1', 'Ethiopia Filter, 1 kg bag'],
    ],
    // posted as movement 561, initial entry of stock
    'opening_stock' => [
        ['GRN-BRA-01', 'G270201A', '600'],
        ['GRN-ETH-01', 'G270201B', '300'],
        ['FIL-ETHIO-1000', 'B270301A', '40'],
    ],
];
