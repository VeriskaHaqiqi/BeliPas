<?php

namespace App\Services\Ml;

use App\Contracts\ForecastProviderInterface;

class NullForecastProvider implements ForecastProviderInterface
{
    public function getForecast(string $commodityCode, ?string $marketCode = null): ?array
    {
        return null;
    }

    public function getEvaluationMetrics(string $commodityCode): ?array
    {
        return null;
    }
}
