<?php

namespace App\Services;

use App\Contracts\ForecastProviderInterface;
use App\Data\UserDashboardDemoData;
use App\Models\Commodity;
use App\Models\PriceRecord;
use App\Models\User;
use App\Services\Ml\ForecastContractValidator;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Throwable;

class UserMarketDataService
{
    /**
     * Build dashboard payload from database when active commodities exist,
     * otherwise fall back to labeled demo fixtures.
     *
     * @return array<string, mixed>
     */
    public static function dashboard(?User $user = null): array
    {
        $profile = UserProfilePresenter::forUser($user);

        if (self::hasLiveCommodityCatalog()) {
            $commodities = self::databaseCommodities();
            $signalCounts = array_fill_keys(['BUY NOW', 'WAIT', 'MONITOR'], 0);
            $hasMockForecast = false;
            $hasTestData = false;
            $hasReplay = false;

            foreach ($commodities as $item) {
                $hasReplay = $hasReplay || ($item['is_historical_replay'] ?? false);
                if (isset($item['signal'], $signalCounts[$item['signal']])) {
                    $signalCounts[$item['signal']]++;
                }
                if ($item['is_mock'] ?? false) {
                    $hasMockForecast = true;
                }
                if ($item['is_test_data'] ?? false) {
                    $hasTestData = true;
                }
            }

            $latestRecord = PriceRecord::query()
                ->with('market')
                ->whereHas('commodity', fn ($q) => $q->where('is_active', true))
                ->orderByDesc('price_date')
                ->orderByDesc('id')
                ->first();

            $sources = PriceRecord::query()
                ->whereHas('commodity', fn ($q) => $q->where('is_active', true))
                ->distinct()
                ->pluck('source_name')
                ->filter()
                ->take(3)
                ->implode(', ');

            return [
                'data_source' => 'database',
                'is_mock' => $hasMockForecast,
                'is_test_data' => $hasTestData,
                'is_historical_replay' => $hasReplay,
                'profile' => $profile,
                'market' => $latestRecord?->market?->name ?? 'Belum ada pasar acuan',
                'updated_at_label' => $latestRecord?->price_date?->translatedFormat('d M Y') ?? 'Belum ada pembaruan harga',
                'updated_sources_label' => $sources !== '' ? $sources : 'belum ada sumber harga aktual',
                'commodities' => $commodities,
                'signal_counts' => $signalCounts,
                'demo_savings' => null,
            ];
        }

        $demo = UserDashboardDemoData::dashboard();
        $demo['profile'] = $profile;
        $demo['data_source'] = 'demo';
        $demo['is_mock'] = true;
        $demo['is_test_data'] = false;

        return $demo;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function commodities(): array
    {
        if (self::hasLiveCommodityCatalog()) {
            return self::databaseCommodities();
        }

        return UserDashboardDemoData::commodities();
    }

    /**
     * Build commodity detail + historical price series + ML forecast (if available).
     *
     * @return array<string, mixed>|null
     */
    public static function detail(string $code): ?array
    {
        if (self::hasLiveCommodityCatalog()) {
            $commodity = Commodity::query()
                ->where('code', $code)
                ->where('is_active', true)
                ->first();

            if (! $commodity) {
                return null;
            }

            $latestMarket = PriceRecord::query()
                ->with('market')
                ->where('commodity_id', $commodity->id)
                ->orderByDesc('price_date')
                ->orderByDesc('id')
                ->first();

            $summary = self::mapCommodity($commodity);

            $historyRecords = $latestMarket?->market_id
                ? PriceRecord::query()
                    ->where('commodity_id', $commodity->id)
                    ->where('market_id', $latestMarket->market_id)
                    ->orderByDesc('price_date')
                    ->orderByDesc('id')
                    ->limit(14)
                    ->get()
                    ->reverse()
                    ->values()
                : collect();

            $history = $historyRecords->map(fn (PriceRecord $record): array => [
                'label' => $record->price_date->translatedFormat('d M'),
                'value' => (float) $record->price,
            ])->all();

            $forecastBundle = self::resolveForecast(
                $commodity->code,
                $latestMarket?->market?->code,
                $summary['price_value'],
            );

            return [
                ...$summary,
                'description' => 'Pantau pergerakan harga dan riwayat harga komoditas untuk membantu perencanaan belanja usaha Anda.',
                'updated_at_label' => $summary['updated_at_label'] ?? 'Belum ada pembaruan',
                'history' => $history,
                'forecast' => $forecastBundle['forecast'],
                'forecast_available' => $forecastBundle['available'],
                'forecast_updated_at' => $forecastBundle['generated_at'],
                'model_version' => $forecastBundle['model_version'],
                'is_mock' => $forecastBundle['is_mock'],
                'is_historical_replay' => $forecastBundle['is_historical_replay'],
                'recommendation' => $forecastBundle['recommendation'],
            ];
        }

        $demo = UserDashboardDemoData::detail($code);
        if ($demo !== null) {
            $demo['data_source'] = 'demo';
            $demo['is_mock'] = true;
            $demo['is_test_data'] = false;
            $demo['forecast_available'] = count($demo['forecast'] ?? []) > 1;
        }

        return $demo;
    }

    /**
     * Build recommendation center payload driven by ForecastProviderInterface + RecommendationService.
     *
     * @return array<string, mixed>
     */
    public static function recommendations(): array
    {
        if (self::hasLiveCommodityCatalog()) {
            $commodities = self::databaseCommodities();
            $counts = array_fill_keys(['BUY NOW', 'WAIT', 'MONITOR'], 0);
            $items = [];
            $hasMock = false;
            $hasTestData = false;
            $hasReplay = false;

            foreach ($commodities as $commodity) {
                $detail = self::detail($commodity['id']);
                $hasReplay = $hasReplay || ($detail['is_historical_replay'] ?? false);
                $rec = $detail['recommendation'] ?? ['available' => false, 'signal' => null, 'reason' => 'Forecast harga 1–7 hari belum tersedia.'];
                $available = (bool) ($rec['available'] ?? false);
                $signal = $available ? ($rec['signal'] ?? null) : null;

                if ($signal !== null && isset($counts[$signal])) {
                    $counts[$signal]++;
                }
                if ($detail['is_mock'] ?? false) {
                    $hasMock = true;
                }
                if ($commodity['is_test_data'] ?? false) {
                    $hasTestData = true;
                }

                $futureForecast = array_slice($detail['forecast'] ?? [], 1);
                $day3 = $futureForecast[2] ?? null;

                $items[] = [
                    ...$commodity,
                    'current_price_value' => $commodity['price_value'] ?? 0,
                    'recommendation_available' => $available && $signal !== null,
                    'recommendation' => $signal,
                    'average_forecast_value' => $rec['average_forecast'] ?? null,
                    'expected_change_percent' => $rec['expected_change_percent'] ?? null,
                    'forecast_3d_value' => $day3['value'] ?? null,
                    'forecast_3d_change_percent' => $day3['change_percent'] ?? null,
                    'recommendation_reason' => $rec['reason'] ?? 'Forecast harga 1–7 hari belum tersedia atau belum tervalidasi.',
                    'is_mock' => (bool) ($detail['is_mock'] ?? false),
                ];
            }

            $latestRecord = PriceRecord::query()
                ->with('market')
                ->whereHas('commodity', fn ($q) => $q->where('is_active', true))
                ->orderByDesc('price_date')
                ->orderByDesc('id')
                ->first();

            return [
                'data_source' => 'database',
                'is_mock' => $hasMock,
                'is_test_data' => $hasTestData,
                'is_historical_replay' => $hasReplay,
                'items' => $items,
                'counts' => $counts,
                'unavailable_count' => count($items) - array_sum($counts),
                'updated_at_label' => $latestRecord?->price_date?->translatedFormat('d M Y') ?? 'Belum ada pembaruan',
                'market' => $latestRecord?->market?->name ?? 'Pasar acuan database',
                'demo_savings' => null,
            ];
        }

        $demo = UserDashboardDemoData::recommendations();
        $demo['data_source'] = 'demo';
        $demo['is_mock'] = true;
        $demo['is_test_data'] = false;

        return $demo;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function related(string $code): array
    {
        return array_values(array_filter(
            self::commodities(),
            fn (array $item): bool => $item['id'] !== $code,
        ));
    }

    public static function hasLiveCommodityCatalog(): bool
    {
        if (! Schema::hasTable('commodities') || ! Schema::hasTable('price_records')) {
            return false;
        }

        return Commodity::query()->where('is_active', true)->exists();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function databaseCommodities(): array
    {
        /** @var Collection<int, Commodity> $commodities */
        $commodities = Commodity::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        return $commodities
            ->map(fn (Commodity $commodity): array => self::mapCommodity($commodity))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private static function mapCommodity(Commodity $commodity): array
    {
        $latest = PriceRecord::query()
            ->with('market')
            ->where('commodity_id', $commodity->id)
            ->orderByDesc('price_date')
            ->orderByDesc('id')
            ->first();

        $previous = $latest
            ? PriceRecord::query()
                ->where('commodity_id', $commodity->id)
                ->where('market_id', $latest->market_id)
                ->where(function ($query) use ($latest) {
                    $query->where('price_date', '<', $latest->price_date)
                        ->orWhere(function ($sub) use ($latest) {
                            $sub->where('price_date', $latest->price_date)
                                ->where('id', '<', $latest->id);
                        });
                })
                ->orderByDesc('price_date')
                ->orderByDesc('id')
                ->first()
            : null;

        $latestPrice = $latest ? (float) $latest->price : null;
        $previousPrice = $previous ? (float) $previous->price : null;
        $nominalDelta = ($latestPrice !== null && $previousPrice !== null)
            ? $latestPrice - $previousPrice
            : null;
        $percentDelta = ($nominalDelta !== null && $previousPrice > 0)
            ? ($nominalDelta / $previousPrice) * 100
            : null;

        $isTestData = $latest !== null && (
            str_contains(strtoupper((string) $latest->source_name), 'PENGUJIAN')
            || str_contains(strtoupper((string) $latest->source_name), 'MOCK')
        );

        [$category, $icon, $iconTone, $chart] = self::visualMeta($commodity);

        $forecastBundle = self::resolveForecast(
            $commodity->code,
            $latest?->market?->code,
            $latestPrice,
        );
        $rec = $forecastBundle['recommendation'];
        $hasRecommendation = (bool) ($rec['available'] ?? false);
        $signal = $hasRecommendation ? $rec['signal'] : null;

        $deltaTone = 'monitor';
        $deltaIcon = 'dashboard-price-change.svg';
        $deltaText = 'Belum ada data harga aktual';
        $trendText = 'Belum tersedia';
        $trendTone = 'monitor';

        if ($latestPrice !== null && $nominalDelta === null) {
            $deltaText = 'Data awal (belum ada harga pembanding)';
            $trendText = 'Data awal';
        } elseif ($nominalDelta !== null) {
            $absNominal = number_format(abs($nominalDelta), 0, ',', '.');
            $percentFormatted = number_format(abs($percentDelta ?? 0), 1, ',', '.');

            if ($nominalDelta > 0) {
                $deltaTone = 'buy';
                $deltaIcon = 'dashboard-price-change-up.svg';
                $deltaText = "naik Rp{$absNominal} dari sebelumnya (+{$percentFormatted}%)";
                $trendText = 'Cenderung Naik';
                $trendTone = 'buy';
            } elseif ($nominalDelta < 0) {
                $deltaTone = 'wait';
                $deltaIcon = 'dashboard-price-change-down.svg';
                $deltaText = "turun Rp{$absNominal} dari sebelumnya (-{$percentFormatted}%)";
                $trendText = 'Cenderung Turun';
                $trendTone = 'wait';
            } else {
                $deltaText = 'stabil (selisih Rp0 dari sebelumnya)';
                $trendText = 'Konstan';
            }
        }

        if ($hasRecommendation) {
            $expectedPct = number_format(abs((float) $rec['expected_change_percent']), 1, ',', '.');
            $signalDetail = match ($signal) {
                'BUY NOW' => "+{$expectedPct}% rata-rata prakiraan 1–7 hari",
                'WAIT' => "-{$expectedPct}% rata-rata prakiraan 1–7 hari",
                default => "Perubahan {$expectedPct}% dalam rentang pantau",
            };
            $reason = $rec['reason'];
        } else {
            $signalDetail = 'Prakiraan 1–7 hari belum tersedia';
            $reason = $latestPrice !== null
                ? ($rec['reason'] ?? 'Sinyal rekomendasi tersedia setelah forecast 1–7 hari tervalidasi.')
                : 'Belum ada catatan harga untuk komoditas ini.';
        }

        return [
            'id' => $commodity->code,
            'commodity_id' => $commodity->id,
            'name' => $commodity->name,
            'category' => $category,
            'market' => $latest?->market?->name ?? 'Pasar belum ditentukan',
            'icon' => $icon,
            'icon_tone' => $iconTone,
            'signal' => $signal,
            'signal_icon' => $signal === 'BUY NOW' ? 'dashboard-estimate-up.svg' : ($signal === 'WAIT' ? 'dashboard-trend-down.svg' : 'dashboard-trend-eye.svg'),
            'signal_detail' => $signalDetail,
            'signal_direction' => $forecastBundle['trend'],
            'price' => $latestPrice !== null ? number_format($latestPrice, 0, ',', '.') : null,
            'price_value' => $latestPrice,
            'previous_price' => $previousPrice !== null ? number_format($previousPrice, 0, ',', '.') : null,
            'previous_price_value' => $previousPrice,
            'nominal_delta' => $nominalDelta,
            'percent_delta' => $percentDelta,
            'unit' => $commodity->unit,
            'delta_icon' => $deltaIcon,
            'delta_tone' => $deltaTone,
            'delta' => $deltaText,
            'trend' => $trendText,
            'trend_tone' => $trendTone,
            'chart' => $chart,
            'reason' => $reason,
            'footnote' => $latest?->source_name ?? 'Menunggu data harga',
            'updated_at_label' => $latest?->price_date?->translatedFormat('d M Y') ?? 'Belum tersedia',
            'data_source' => 'database',
            'is_mock' => $forecastBundle['is_mock'],
            'is_historical_replay' => $forecastBundle['is_historical_replay'],
            'is_test_data' => $isTestData,
        ];
    }

    /**
     * Resolve and validate 1-7 day forecast from the bound ForecastProviderInterface.
     *
     * @return array<string, mixed>
     */
    private static function resolveForecast(string $commodityCode, ?string $marketCode, ?float $currentPrice): array
    {
        $recommendationService = app(RecommendationService::class);
        $unavailable = [
            'available' => false,
            'forecast' => [],
            'recommendation' => $recommendationService->evaluate($currentPrice ?? 0.0, []),
            'trend' => 'stable',
            'generated_at' => null,
            'model_version' => null,
            'is_mock' => false,
            'is_historical_replay' => false,
        ];

        try {
            $provider = app(ForecastProviderInterface::class);
            $raw = $provider->getForecast($commodityCode, $marketCode);
        } catch (Throwable) {
            return $unavailable;
        }

        if ($raw === null) {
            return $unavailable;
        }

        try {
            $validator = app(ForecastContractValidator::class);
            $normalized = $validator->normalize($raw);
        } catch (Throwable) {
            return $unavailable;
        }

        $basePrice = ($currentPrice !== null && $currentPrice > 0)
            ? $currentPrice
            : (float) $normalized['current_price'];

        $futurePrices = array_column($normalized['predictions'], 'predicted_price');
        $recommendation = $recommendationService->evaluate($basePrice, $futurePrices);

        if (! ($recommendation['available'] ?? false)) {
            return $unavailable;
        }

        $sourceDate = Carbon::parse($normalized['source_last_date']);
        $rows = [[
            'label' => ($normalized['is_historical_replay'] ?? false) ? 'Tanggal acuan' : 'Hari ini',
            'date' => $sourceDate->translatedFormat('d M Y'),
            'weekday' => ($normalized['is_historical_replay'] ?? false) ? 'Tanggal acuan' : 'Hari ini',
            'value' => $basePrice,
            'change' => 0.0,
            'change_percent' => '0.0%',
            'signal' => $recommendation['signal'],
        ]];

        foreach ($normalized['predictions'] as $item) {
            $forecastDate = Carbon::parse($item['forecast_date']);
            $predicted = (float) $item['predicted_price'];
            $diff = $predicted - $basePrice;
            $pct = $basePrice > 0 ? ($diff / $basePrice) * 100 : 0.0;

            $rows[] = [
                'label' => '+'.$item['horizon'].' hari',
                'date' => $forecastDate->translatedFormat('d M Y'),
                'weekday' => $forecastDate->translatedFormat('l'),
                'value' => $predicted,
                'change' => $diff,
                'change_percent' => number_format($pct, 1).'%',
                'signal' => $recommendation['signal'],
            ];
        }

        return [
            'available' => true,
            'forecast' => $rows,
            'recommendation' => $recommendation,
            'trend' => $normalized['trend'],
            'generated_at' => $normalized['generated_at'],
            'model_version' => $normalized['model_version'],
            'is_mock' => (bool) ($normalized['is_mock'] ?? false),
            'is_historical_replay' => (bool) ($normalized['is_historical_replay'] ?? false),
        ];
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: string}
     */
    private static function visualMeta(Commodity $commodity): array
    {
        $haystack = strtoupper($commodity->code.' '.$commodity->name);

        return match (true) {
            str_contains($haystack, 'BERAS') => ['Beras', 'belipas-beranda/beras.jpg', 'rice', 'dashboard-chart-onion.svg'],
            str_contains($haystack, 'SAPI') => ['Daging Sapi', 'belipas-beranda/sapi.jpg', 'beef', 'dashboard-chart-chicken.svg'],
            str_contains($haystack, 'GULA') => ['Gula Pasir', 'belipas-beranda/gula.jpg', 'sugar', 'dashboard-chart-oil.svg'],
            str_contains($haystack, 'CABAI') => ['Cabai', 'dashboard-chili.svg', 'buy', 'dashboard-chart-chili.svg'],
            str_contains($haystack, 'BAWANG') && str_contains($haystack, 'PUTIH') => ['Bawang', 'belipas-beranda/bawang-putih.jpg', 'onion', 'dashboard-chart-onion.svg'],
            str_contains($haystack, 'BAWANG') => ['Bawang', 'dashboard-onion.svg', 'onion', 'dashboard-chart-onion.svg'],
            str_contains($haystack, 'MINYAK') => ['Minyak Goreng', 'dashboard-oil.svg', 'oil', 'dashboard-chart-oil.svg'],
            str_contains($haystack, 'TELUR') => ['Telur', 'dashboard-eggs.svg', 'eggs', 'dashboard-chart-eggs.svg'],
            str_contains($haystack, 'AYAM') => ['Ayam', 'dashboard-chicken.svg', 'chicken', 'dashboard-chart-chicken.svg'],
            default => ['Lainnya', 'dashboard-nav-commodities.svg', 'wait', 'dashboard-chart-onion.svg'],
        };
    }
}
