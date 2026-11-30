<?php

namespace App\Services\Ml;

use App\Services\RecommendationService;
use InvalidArgumentException;

class ForecastContractValidator
{
    public function __construct(
        private readonly RecommendationService $recommendationService,
    ) {}

    /**
     * Validate and normalize an ML forecast payload (based on Database Design Draft §6).
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function normalize(array $payload): array
    {
        foreach (['run_key', 'commodity_code', 'market_code', 'source_last_date', 'current_price', 'model_version', 'generated_at', 'predictions'] as $field) {
            if (! array_key_exists($field, $payload) || $payload[$field] === null || $payload[$field] === '') {
                throw new InvalidArgumentException("Missing required ML forecast field: {$field}");
            }
        }

        $currentPrice = is_numeric($payload['current_price']) ? (float) $payload['current_price'] : 0.0;
        if (! is_finite($currentPrice) || $currentPrice <= 0) {
            throw new InvalidArgumentException('ML forecast current_price must be positive.');
        }

        $sourceDate = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $payload['source_last_date']);
        if (! $sourceDate || $sourceDate->format('Y-m-d') !== $payload['source_last_date']) {
            throw new InvalidArgumentException('Invalid ML source date.');
        }

        $predictions = $payload['predictions'];
        if (! is_array($predictions) || count($predictions) !== 7) {
            throw new InvalidArgumentException('ML forecast predictions must contain exactly 7 horizons.');
        }

        $normalizedPredictions = [];
        $prices = [];
        $seenHorizons = [];

        foreach ($predictions as $item) {
            if (! is_array($item) || ! isset($item['horizon'], $item['forecast_date'], $item['predicted_price'])) {
                throw new InvalidArgumentException('Each ML prediction item must include horizon, forecast_date, and predicted_price.');
            }

            $horizon = (int) $item['horizon'];
            $predictedPrice = is_numeric($item['predicted_price']) ? (float) $item['predicted_price'] : 0.0;

            if ((string) $horizon !== (string) $item['horizon'] || $horizon < 1 || $horizon > 7 || isset($seenHorizons[$horizon]) || ! is_finite($predictedPrice) || $predictedPrice <= 0) {
                throw new InvalidArgumentException("Invalid ML horizon or predicted_price at horizon {$horizon}.");
            }
            if ($item['forecast_date'] !== $sourceDate->modify('+'.$horizon.' days')->format('Y-m-d')) {
                throw new InvalidArgumentException('ML forecast date does not match its horizon.');
            }

            $seenHorizons[$horizon] = true;
            $prices[$horizon] = $predictedPrice;
            $normalizedPredictions[$horizon] = [
                'horizon' => $horizon,
                'forecast_date' => (string) $item['forecast_date'],
                'predicted_price' => round($predictedPrice, 2),
                'change' => round($predictedPrice - $currentPrice, 2),
                'change_percent' => round((($predictedPrice - $currentPrice) / $currentPrice) * 100, 2),
            ];
        }

        ksort($normalizedPredictions);
        ksort($prices);

        $recommendation = $this->recommendationService->evaluate($currentPrice, array_values($prices));

        $trend = match ($recommendation['signal']) {
            'BUY NOW' => 'up',
            'WAIT' => 'down',
            default => 'stable',
        };

        return [
            'run_key' => (string) $payload['run_key'],
            'commodity_code' => (string) $payload['commodity_code'],
            'market_code' => (string) $payload['market_code'],
            'source_last_date' => (string) $payload['source_last_date'],
            'current_price' => round($currentPrice, 2),
            'model_version' => (string) $payload['model_version'],
            'generated_at' => (string) $payload['generated_at'],
            'trend' => $trend,
            'predictions' => array_values($normalizedPredictions),
            'recommendation' => $recommendation,
            'is_mock' => (bool) ($payload['is_mock'] ?? false),
            'is_historical_replay' => (bool) ($payload['is_historical_replay'] ?? false),
        ];
    }
}
