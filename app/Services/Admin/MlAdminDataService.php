<?php

namespace App\Services\Admin;

use App\Contracts\ForecastProviderInterface;
use App\Models\Commodity;
use App\Models\DataImport;
use App\Models\Market;
use App\Models\PriceRecord;
use App\Services\UserMarketDataService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class MlAdminDataService
{
    public function __construct(private readonly ForecastProviderInterface $provider) {}

    /** @return array<int, array<string, mixed>> */
    public function forecasts(): array
    {
        $pairs = DB::table('price_records')
            ->join('commodities', 'commodities.id', '=', 'price_records.commodity_id')
            ->join('markets', 'markets.id', '=', 'price_records.market_id')
            ->where('commodities.is_active', true)
            ->where('markets.is_active', true)
            ->select('commodities.code as commodity_code', 'commodities.name as commodity_name', 'commodities.unit',
                'markets.code as market_code', 'markets.name as market_name', 'markets.scope_type')
            ->distinct()
            ->orderBy('commodities.name')
            ->orderBy('markets.name')
            ->get();

        try {
            $release = app(ModelReleaseService::class)->read();
            foreach ($release['series'] as $series) {
                if ($pairs->contains(fn ($pair) => $pair->commodity_code === $series['commodity_code'] && $pair->market_code === $series['market_code'])) {
                    continue;
                }
                $commodity = Commodity::where('code', $series['commodity_code'])->first();
                $market = Market::where('code', $series['market_code'])->first();
                $pairs->push((object) [
                    'commodity_code' => $series['commodity_code'], 'commodity_name' => $commodity?->name ?? $series['commodity_code'],
                    'market_code' => $series['market_code'], 'market_name' => $market?->name ?? $series['market_code'],
                    'unit' => $commodity?->unit ?? $series['unit'], 'scope_type' => $market?->scope_type ?? $series['market_scope_type'],
                ]);
            }
        } catch (\Throwable) {
            // An unconfigured release must not prevent database monitoring.
        }

        $rows = [];
        foreach ($pairs as $pair) {
            $latest = PriceRecord::query()
                ->whereHas('commodity', fn ($query) => $query->where('code', $pair->commodity_code))
                ->whereHas('market', fn ($query) => $query->where('code', $pair->market_code))
                ->orderByDesc('price_date')
                ->first();
            try {
                $forecast = $this->provider->getForecast($pair->commodity_code, $pair->market_code);
            } catch (\Throwable) {
                $forecast = null;
            }

            $rows[] = [
                'commodity_code' => $pair->commodity_code,
                'commodity_name' => $pair->commodity_name,
                'market_code' => $pair->market_code,
                'market_name' => $pair->market_name,
                'scope_type' => $pair->scope_type,
                'unit' => $pair->unit,
                'available' => $forecast !== null,
                'price' => $forecast['current_price'] ?? ($latest ? (float) $latest->price : null),
                'source_date' => $forecast['source_last_date'] ?? $latest?->price_date?->format('Y-m-d'),
                'model_version' => $forecast['model_version'] ?? null,
                'generated_at' => $forecast['generated_at'] ?? null,
                'run_key' => $forecast['run_key'] ?? null,
                'is_mock' => (bool) ($forecast['is_mock'] ?? false),
                'is_historical_replay' => (bool) ($forecast['is_historical_replay'] ?? false),
                'predictions' => $forecast['predictions'] ?? [],
            ];
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    public function dashboard(): array
    {
        $rows = $this->forecasts();
        $available = array_values(array_filter($rows, fn (array $row) => $row['available']));
        $versions = array_values(array_unique(array_filter(array_column($available, 'model_version'))));
        $generated = array_values(array_filter(array_column($available, 'generated_at')));
        $latestGeneratedAt = null;
        foreach ($generated as $timestamp) {
            try {
                $parsed = Carbon::parse($timestamp);
                if ($latestGeneratedAt === null || $parsed->greaterThan($latestGeneratedAt)) {
                    $latestGeneratedAt = $parsed;
                }
            } catch (\Throwable) {
                // Provider contract validation remains authoritative; omit malformed display metadata.
            }
        }

        $recommendations = UserMarketDataService::recommendations();
        $recommendationAvailable = $recommendations['data_source'] === 'database'
            ? count(array_filter($recommendations['items'], fn (array $item) => $item['recommendation_available'] ?? false))
            : 0;

        return [
            'mlMode' => config('belipas.ml.mode', 'unconfigured'),
            'bundleStatus' => app(ForecastHealthService::class)->status(),
            'latestImport' => DataImport::latest('id')->first(),
            'batchEnvironmentReady' => config('belipas.ml.mode') === 'batch'
                && filled(config('belipas.ml.training_path'))
                && filled(config('belipas.ml.bundle_path'))
                && filled(config('belipas.ml.python_binary')),
            'forecastCount' => count($available),
            'historicalForecastCount' => count(array_filter($available, fn (array $row) => $row['is_historical_replay'])),
            'seriesCount' => count($rows),
            'modelVersions' => $versions,
            'generatedAt' => $latestGeneratedAt,
            'recommendationAvailable' => $recommendationAvailable,
            'recommendationTotal' => $recommendations['data_source'] === 'database' ? count($recommendations['items']) : 0,
            'recommendationCounts' => $recommendations['counts'] ?? ['BUY NOW' => 0, 'WAIT' => 0, 'MONITOR' => 0],
            'recommendationDataReady' => $recommendations['data_source'] === 'database',
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function evaluations(): array
    {
        $codes = Commodity::query()->where('is_active', true)
            ->whereHas('priceRecords', fn ($query) => $query->whereHas('market', fn ($market) => $market->where('is_active', true)))
            ->orderBy('name')->get(['code', 'name'])->keyBy('code');

        $rows = [];
        foreach ($codes as $code => $commodity) {
            try {
                $metrics = $this->provider->getEvaluationMetrics($code);
            } catch (\Throwable) {
                $metrics = null;
            }
            if ($metrics === null) {
                $rows[] = ['commodity' => $commodity, 'available' => false, 'metrics' => null, 'market' => null];

                continue;
            }

            $market = Market::query()->where('code', $metrics['market_code'] ?? '')->first();
            $rows[] = ['commodity' => $commodity, 'available' => true, 'metrics' => $metrics, 'market' => $market];
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    public function recommendations(): array
    {
        $data = UserMarketDataService::recommendations();
        if (($data['data_source'] ?? null) !== 'database') {
            return ['available' => false, 'items' => [], 'counts' => ['BUY NOW' => 0, 'WAIT' => 0, 'MONITOR' => 0]];
        }

        foreach ($data['items'] as &$item) {
            $record = PriceRecord::query()->with(['commodity', 'market'])
                ->whereHas('commodity', fn ($query) => $query->where('code', $item['id'])->where('is_active', true))
                ->orderByDesc('price_date')->orderByDesc('id')->first();
            $item['market_name'] = $record?->market?->name;
            $item['market_code'] = $record?->market?->code;
            $item['unit'] = $record?->commodity?->unit;
            $item['source_date'] = $record?->price_date?->format('Y-m-d');
        }
        unset($item);

        return ['available' => true, 'items' => $data['items'], 'counts' => $data['counts'],
            'is_historical_replay' => (bool) ($data['is_historical_replay'] ?? false)];
    }
}
