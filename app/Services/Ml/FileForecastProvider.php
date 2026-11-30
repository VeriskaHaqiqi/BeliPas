<?php

namespace App\Services\Ml;

use App\Contracts\ForecastProviderInterface;
use App\Models\PriceRecord;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

final class FileForecastProvider implements ForecastProviderInterface
{
    private ?array $bundle = null;

    private bool $loaded = false;

    public function __construct(private readonly ForecastContractValidator $validator) {}

    private function bundle(): ?array
    {
        if ($this->loaded) {
            return $this->bundle;
        }
        $this->loaded = true;
        $path = config('belipas.ml.bundle_path');
        if (! is_string($path) || ! is_file($path) || filesize($path) > 10 * 1024 * 1024) {
            return null;
        }
        $bundle = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (($bundle['schema'] ?? null) !== 'belipas.forecast-bundle.v1'
            || ! in_array($bundle['mode'] ?? null, ['live', 'historical_replay'], true)
            || ! is_array($bundle['series'] ?? null) || empty($bundle['model_version'])) {
            return null;
        }
        foreach (['source_sha256', 'release_sha256'] as $field) {
            if (! preg_match('/^[a-f0-9]{64}$/', $bundle[$field] ?? '')) {
                return null;
            }
        }
        $generated = Carbon::parse($bundle['generated_at']);
        if ($generated->isAfter(now()->addMinutes(5))
            || ($bundle['mode'] === 'live' && $generated->isBefore(now()->subSeconds(max(1, config('belipas.ml.max_bundle_age_seconds')))))) {
            return null;
        }
        $keys = [];
        foreach ($bundle['series'] as $item) {
            $key = ($item['commodity_code'] ?? '').'|'.($item['market_code'] ?? '');
            if (isset($keys[$key])) {
                return null;
            }
            $keys[$key] = true;
        }

        return $this->bundle = $bundle;
    }

    private function item(string $commodityCode, ?string $marketCode): ?array
    {
        $bundle = $this->bundle();
        if (! $bundle || config('belipas.ml.mode') !== 'batch') {
            return null;
        }
        $replay = $bundle['mode'] === 'historical_replay';
        if ($replay && (! app()->environment(['local', 'testing']) || ! config('belipas.ml.allow_historical_replay'))) {
            return null;
        }
        $matches = array_values(array_filter($bundle['series'], fn ($item) => ($item['commodity_code'] ?? null) === $commodityCode
            && ($marketCode === null || ($item['market_code'] ?? null) === $marketCode)));
        // Metrics requests lack a market argument: ambiguity must not select an arbitrary market.
        if (count($matches) !== 1) {
            return null;
        }
        $item = $matches[0];
        if (! isset($item['is_mock'], $item['is_historical_replay']) || ! is_bool($item['is_mock'])
            || ! is_bool($item['is_historical_replay']) || $item['is_mock'] !== $replay
            || $item['is_historical_replay'] !== $replay || $item['model_version'] !== $bundle['model_version']) {
            return null;
        }
        $latest = PriceRecord::query()->with(['commodity', 'market'])
            ->whereHas('commodity', fn ($q) => $q->where('code', $commodityCode)->where('is_active', true))
            ->whereHas('market', fn ($q) => $q->where('code', $item['market_code'])->where('is_active', true))
            ->orderByDesc('price_date')->first();
        if (! $latest || $latest->price_date->format('Y-m-d') !== $item['source_last_date']
            || abs((float) $latest->price - (float) $item['current_price']) > 0.005
            || $latest->source_name !== ($item['source_name'] ?? null)
            || $latest->commodity->unit !== ($item['unit'] ?? null)
            || $latest->market->scope_type !== ($item['market_scope_type'] ?? null)) {
            return null;
        }
        if (! $replay && $item['source_last_date'] !== now('Asia/Jakarta')->format('Y-m-d')) {
            return null;
        }
        $this->validator->normalize($item);

        return $item;
    }

    public function getForecast(string $commodityCode, ?string $marketCode = null): ?array
    {
        if ($marketCode === null) {
            return null;
        }
        try {
            $item = $this->item($commodityCode, $marketCode);

            return $item ? $this->validator->normalize($item) : null;
        } catch (Throwable $error) {
            Log::warning('Forecast bundle rejected', ['reason' => $error->getMessage()]);

            return null;
        }
    }

    public function getEvaluationMetrics(string $commodityCode): ?array
    {
        try {
            $item = $this->item($commodityCode, null);
            $evaluation = $item['evaluation'] ?? null;
            if (! is_array($evaluation) || ($evaluation['samples'] ?? 0) < 1) {
                return null;
            }
            foreach (['selected', 'xgboost', 'persistence', 'moving_average'] as $method) {
                foreach (['mae', 'rmse', 'mape_pct'] as $metric) {
                    $value = $evaluation['methods'][$method][$metric] ?? null;
                    if (! is_numeric($value) || ! is_finite((float) $value) || $value < 0) {
                        return null;
                    }
                }
            }

            return [
                ...$evaluation,
                'mae' => $evaluation['methods']['selected']['mae'],
                'rmse' => $evaluation['methods']['selected']['rmse'],
                'mape' => $evaluation['methods']['selected']['mape_pct'],
                'model_version' => $item['model_version'],
                'unit' => $item['unit'],
                'market_code' => $item['market_code'],
            ];
        } catch (Throwable) {
            return null;
        }
    }
}
