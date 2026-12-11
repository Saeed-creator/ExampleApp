<?php

return [
    // Shown on the public pages (privacy, terms, support, delete account).
    // Keep minimum_age in sync with AppConfig.minimumAge in the mobile app.
    'minimum_age' => (int) env('MINIMUM_AGE', 16),

    // Fixed dates shown as "Last updated". Change them only when the text of the page changes.
    'privacy_updated' => 'November 18, 2026',
    'terms_updated' => 'November 18, 2026',

    // predictions:check alerts when the next N days are not complete.
    'min_days_ahead' => (int) env('PREDICTIONS_MIN_DAYS_AHEAD', 3),

    // Placeholder seeder: how many months from this one it fills (real text: predictions:import).
    'seed_months' => (int) env('PREDICTION_SEED_MONTHS', 2),

    'support_email' => env('SUPPORT_EMAIL', 'support@example.com'),

    'company_name' => env('COMPANY_NAME', env('APP_NAME', 'Zodiac Blend')),
];
