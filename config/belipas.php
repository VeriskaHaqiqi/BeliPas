<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Recommendation Engine Configuration (Week 2 Foundation)
    |--------------------------------------------------------------------------
    |
    | Initial threshold tau = 5.0% follows Bab III design specification.
    | Final calibration remains pending until ML validation metrics are ready.
    |
    */
    'recommendation' => [
        'threshold_percent' => (float) env('BELIPAS_RECOMMENDATION_THRESHOLD', 5.0),
        'required_horizons' => 7,
    ],

    /*
    |--------------------------------------------------------------------------
    | Machine Learning Integration Configuration
    |--------------------------------------------------------------------------
    |
    | Modes: 'unconfigured' (default), 'batch', 'mock' (dev/testing only).
    |
    */
    'ml' => [
        'mode' => env('BELIPAS_ML_MODE', 'unconfigured'),
        'endpoint_url' => env('BELIPAS_ML_ENDPOINT_URL'),
        'timeout_seconds' => (int) env('BELIPAS_ML_TIMEOUT', 10),
        'bundle_path' => env('BELIPAS_ML_BUNDLE_PATH', storage_path('app/private/forecasts/current.json')),
        'allow_historical_replay' => (bool) env('BELIPAS_ML_ALLOW_REPLAY', false),
        'max_bundle_age_seconds' => (int) env('BELIPAS_ML_MAX_AGE', 172800),
        'python_binary' => env('BELIPAS_ML_PYTHON', 'python3'),
        'training_path' => env('BELIPAS_ML_TRAINING_PATH'),
    ],
];
