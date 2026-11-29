<?php
return [
    // Delay bands (hours late): up to low = LOW, up to medium = MEDIUM, above = HIGH. Default follows the course brief example (6 / 24).
    'delay' => [
        'low_hours' => (float) env('DELAY_LOW_HOURS', 6),
        'medium_hours' => (float) env('DELAY_MEDIUM_HOURS', 24),
    ],

    // Currency used for totals on the dashboard. Must be a key in 'rates'.
    'base_currency' => env('BASE_CURRENCY', 'USD'),

    // DEMO exchange rates: units of each currency per 1 USD. Static on purpose (no external dependency, tests stay deterministic).
    // In production replace with a rate API or an admin-managed table. The rate used is stored on each shipment at creation.
    'rates' => [
        'USD' => 1.0, 'EUR' => 0.92, 'GBP' => 0.79, 'SGD' => 1.34, 'IDR' => 16000.0,
        'JPY' => 150.0, 'CNY' => 7.2, 'AUD' => 1.52, 'KRW' => 1350.0,
    ],
];
