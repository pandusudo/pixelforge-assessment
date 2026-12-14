<?php

return [
    'admin_grants' => [
        'max_cents' => (int) env('ADMIN_CREDIT_GRANT_MAX_CENTS', 1000),
        'daily_max_cents' => (int) env('ADMIN_CREDIT_GRANT_DAILY_MAX_CENTS', 5000),
    ],
];
