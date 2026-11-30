<?php

namespace App\Contracts;

interface ForecastProviderInterface
{
    /**
     * Retrieve 1-7 day forecast payload for a commodity (and optional market).
     * Returns null when ML predictions are not yet available.
     *
     * @return array<string, mixed>|null
     */
    public function getForecast(string $commodityCode, ?string $marketCode = null): ?array;

    /**
     * Retrieve model evaluation metrics (MAE, RMSE, MAPE, baseline) if available.
     *
     * @return array<string, mixed>|null
     */
    public function getEvaluationMetrics(string $commodityCode): ?array;
}
