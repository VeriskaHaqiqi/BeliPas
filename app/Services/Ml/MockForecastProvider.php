<?php

namespace App\Services\Ml;

use App\Contracts\ForecastProviderInterface;

/**
 * Development & testing mock provider ONLY.
 * Never bind as the default production provider; all outputs are labeled is_mock = true.
 */
class MockForecastProvider implements ForecastProviderInterface
{
    public function __construct(
        private readonly ForecastContractValidator $validator,
    ) {}

    public function getForecast(string $commodityCode, ?string $marketCode = null): ?array
    {
        $payload = [
            'run_key' => 'mock-dev-'.strtolower($commodityCode).'-2026-11-30',
            'commodity_code' => $commodityCode,
            'market_code' => $marketCode ?? 'MOCK_MARKET',
            'source_last_date' => '2026-11-30',
            'current_price' => 50000,
            'model_version' => 'mock-dev-only',
            'generated_at' => '2026-11-30T08:00:00+07:00',
            'is_mock' => true,
            'predictions' => [
                ['horizon' => 1, 'forecast_date' => '2026-12-01', 'predicted_price' => 51500],
                ['horizon' => 2, 'forecast_date' => '2026-12-02', 'predicted_price' => 52500],
                ['horizon' => 3, 'forecast_date' => '2026-12-03', 'predicted_price' => 53500],
                ['horizon' => 4, 'forecast_date' => '2026-12-04', 'predicted_price' => 54000],
                ['horizon' => 5, 'forecast_date' => '2026-12-05', 'predicted_price' => 54200],
                ['horizon' => 6, 'forecast_date' => '2026-12-06', 'predicted_price' => 53800],
                ['horizon' => 7, 'forecast_date' => '2026-12-07', 'predicted_price' => 53500],
            ],
        ];

        return $this->validator->normalize($payload);
    }

    public function getEvaluationMetrics(string $commodityCode): ?array
    {
        return null;
    }
}
