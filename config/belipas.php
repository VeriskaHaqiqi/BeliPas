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
    | Modes: 'unconfigured' (default, returns null), 'mock' (dev/testing only).
    | Final API/batch endpoint contract is pending coordination with ML team.
    |
    */
    'ml' => [
        'mode' => env('BELIPAS_ML_MODE', 'unconfigured'),
        'endpoint_url' => env('BELIPAS_ML_ENDPOINT_URL'),
        'timeout_seconds' => (int) env('BELIPAS_ML_TIMEOUT', 10),
    ],
];
