<?php
// Group scenario parameters: change in .env (e.g. Group A = 6/12, Group B = 6/18, Group C = 6/24)
return [
    'delay' => [
        'low_hours' => (float) env('DELAY_LOW_HOURS', 6),
        'medium_hours' => (float) env('DELAY_MEDIUM_HOURS', 24),
    ],
];
