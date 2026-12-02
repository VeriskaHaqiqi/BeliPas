<?php

namespace App\Data;

use App\Services\RecommendationService;
use Carbon\Carbon;

/**
 * Deterministic simulation fixture for local/testing UI fallback ONLY
 * when no active commodities exist in the database.
 * These values are illustrative only and must never be treated as live market data.
 */
final class UserDashboardDemoData
{
    public static function dashboard(): array
    {
        $commodities = self::commodities();
        $signalCounts = array_fill_keys(['BUY NOW', 'WAIT', 'MONITOR'], 0);

        foreach ($commodities as $commodity) {
            if (isset($commodity['signal'], $signalCounts[$commodity['signal']])) {
                $signalCounts[$commodity['signal']]++;
            }
        }

        return [
            'profile' => [
                'owner_name' => 'Pengguna Simulasi',
                'business_name' => 'Usaha Kuliner UMKM',
                'business_type' => 'Usaha Kuliner UMKM',
                'contact' => 'simulasi@belipas.test',
                'email' => 'simulasi@belipas.test',
                'phone' => '',
                'registered_at_label' => '-',
                'avatar_initials' => 'PS',
                'is_authenticated' => false,
            ],
            'market' => 'Surabaya & Sekitarnya (Simulasi)',
            'updated_at_label' => 'Simulasi Lokal',
            'updated_sources_label' => 'Fixture Simulasi BeliPas',
            'commodities' => $commodities,
            'signal_counts' => $signalCounts,
            'demo_savings' => null,
        ];
    }

    public static function commodities(): array
    {
        $definitions = self::seriesDefinitions();
        $items = [];

        foreach ($definitions as $id => $def) {
            $detail = self::buildCommodity($id, $def);
            unset($detail['history'], $detail['forecast'], $detail['description']);
            $items[] = $detail;
        }

        return $items;
    }

    public static function recommendations(): array
    {
        $items = [];
        $counts = array_fill_keys(['BUY NOW', 'WAIT', 'MONITOR'], 0);

        foreach (self::seriesDefinitions() as $id => $def) {
            $detail = self::buildCommodity($id, $def);
            $rec = $detail['recommendation'];
            $signal = $rec['available'] ? $rec['signal'] : null;

            if ($signal !== null && isset($counts[$signal])) {
                $counts[$signal]++;
            }

            $futureForecast = array_slice($detail['forecast'], 1);
            $day3 = $futureForecast[2] ?? null;

            $items[] = [
                ...$detail,
                'current_price_value' => $detail['price_value'],
                'recommendation_available' => $signal !== null,
                'recommendation' => $signal,
                'average_forecast_value' => $rec['average_forecast'],
                'expected_change_percent' => $rec['expected_change_percent'],
                'forecast_3d_value' => $day3['value'] ?? null,
                'forecast_3d_change_percent' => $day3['change_percent'] ?? null,
                'recommendation_reason' => $rec['reason'],
            ];
        }

        return [
            'items' => $items,
            'counts' => $counts,
            'unavailable_count' => count($items) - array_sum($counts),
            'updated_at_label' => 'Simulasi Lokal',
            'market' => 'Surabaya & Sekitarnya (Simulasi)',
            'demo_savings' => null,
        ];
    }

    public static function detail(string $id): ?array
    {
        $definitions = self::seriesDefinitions();
        if (! isset($definitions[$id])) {
            return null;
        }

        return self::buildCommodity($id, $definitions[$id]);
    }

    /**
     * @param  array<string, mixed>  $def
     * @return array<string, mixed>
     */
    private static function buildCommodity(string $id, array $def): array
    {
        $historyValues = $def['history_values'];
        $forecastValues = $def['forecast_values'];
        $currentPrice = (float) end($historyValues);
        $previousPrice = (float) $historyValues[count($historyValues) - 2];
        $nominalDelta = $currentPrice - $previousPrice;
        $percentDelta = $previousPrice > 0 ? ($nominalDelta / $previousPrice) * 100 : 0.0;

        $recommendation = app(RecommendationService::class)->evaluate($currentPrice, $forecastValues);
        $signal = $recommendation['available'] ? $recommendation['signal'] : null;

        $baseDate = Carbon::create(2026, 11, 27);
        $history = [];
        $totalHistory = count($historyValues);
        foreach ($historyValues as $index => $val) {
            $daysAgo = $totalHistory - 1 - $index;
            $date = $baseDate->copy()->subDays($daysAgo);
            $history[] = [
                'label' => $daysAgo === 0 ? 'Hari ini' : $date->translatedFormat('d M'),
                'value' => (float) $val,
            ];
        }

        $forecast = [[
            'label' => 'Hari ini',
            'date' => $baseDate->translatedFormat('d M Y'),
            'weekday' => 'Hari ini',
            'value' => $currentPrice,
            'change' => 0.0,
            'change_percent' => '0.0%',
            'signal' => $signal,
        ]];

        foreach ($forecastValues as $index => $val) {
            $horizon = $index + 1;
            $fDate = $baseDate->copy()->addDays($horizon);
            $diff = (float) $val - $currentPrice;
            $pct = $currentPrice > 0 ? ($diff / $currentPrice) * 100 : 0.0;

            $forecast[] = [
                'label' => "+{$horizon} hari",
                'date' => $fDate->translatedFormat('d M Y'),
                'weekday' => $fDate->translatedFormat('l'),
                'value' => (float) $val,
                'change' => $diff,
                'change_percent' => number_format($pct, 1).'%',
                'signal' => $signal,
            ];
        }

        $absNominal = number_format(abs($nominalDelta), 0, ',', '.');
        $pctFormatted = number_format(abs($percentDelta), 1, ',', '.');
        if ($nominalDelta > 0) {
            $deltaTone = 'buy';
            $deltaIcon = 'dashboard-price-change-up.svg';
            $deltaText = "naik Rp{$absNominal} dari sebelumnya (+{$pctFormatted}%)";
            $trendText = 'Cenderung Naik';
            $trendTone = 'buy';
        } elseif ($nominalDelta < 0) {
            $deltaTone = 'wait';
            $deltaIcon = 'dashboard-price-change-down.svg';
            $deltaText = "turun Rp{$absNominal} dari sebelumnya (-{$pctFormatted}%)";
            $trendText = 'Cenderung Turun';
            $trendTone = 'wait';
        } else {
            $deltaTone = 'monitor';
            $deltaIcon = 'dashboard-price-change.svg';
            $deltaText = 'stabil (selisih Rp0 dari sebelumnya)';
            $trendText = 'Konstan';
            $trendTone = 'monitor';
        }

        $expectedPct = number_format(abs((float) ($recommendation['expected_change_percent'] ?? 0)), 1, ',', '.');
        $signalDetail = match ($signal) {
            'BUY NOW' => "+{$expectedPct}% rata-rata prakiraan 1–7 hari",
            'WAIT' => "-{$expectedPct}% rata-rata prakiraan 1–7 hari",
            'MONITOR' => "Perubahan {$expectedPct}% dalam rentang pantau",
            default => 'Prakiraan 1–7 hari belum tersedia',
        };

        return [
            'id' => $id,
            'name' => $def['name'],
            'category' => $def['category'],
            'market' => $def['market'],
            'icon' => $def['icon'],
            'icon_tone' => $def['icon_tone'],
            'signal' => $signal,
            'signal_icon' => $signal === 'BUY NOW' ? 'dashboard-estimate-up.svg' : ($signal === 'WAIT' ? 'dashboard-trend-down.svg' : 'dashboard-trend-eye.svg'),
            'signal_detail' => $signalDetail,
            'signal_direction' => $signal === 'BUY NOW' ? 'up' : ($signal === 'WAIT' ? 'down' : 'stable'),
            'price' => number_format($currentPrice, 0, ',', '.'),
            'price_value' => $currentPrice,
            'previous_price' => number_format($previousPrice, 0, ',', '.'),
            'previous_price_value' => $previousPrice,
            'nominal_delta' => $nominalDelta,
            'percent_delta' => $percentDelta,
            'unit' => $def['unit'],
            'delta_icon' => $deltaIcon,
            'delta_tone' => $deltaTone,
            'delta' => $deltaText,
            'trend' => $trendText,
            'trend_tone' => $trendTone,
            'chart' => $def['chart'],
            'reason' => $recommendation['reason'],
            'footnote' => 'DATA SIMULASI · Lokal',
            'description' => 'Pantau pergerakan harga dan proyeksi simulasi komoditas untuk perencanaan belanja usaha.',
            'updated_at_label' => 'Simulasi Lokal',
            'history' => $history,
            'forecast' => $forecast,
            'recommendation' => $recommendation,
            'is_mock' => true,
            'is_test_data' => false,
            'data_source' => 'demo',
        ];
    }

    /**
     * Deterministic 14-day history and 7-day forecast series for all 5 demo commodities.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function seriesDefinitions(): array
    {
        return [
            'cabai-rawit-merah' => [
                'name' => 'Cabai Rawit Merah',
                'category' => 'Cabai',
                'market' => 'Pasar Manyar · Simulasi',
                'icon' => 'dashboard-chili.svg',
                'icon_tone' => 'buy',
                'unit' => 'kg',
                'chart' => 'dashboard-chart-chili.svg',
                'history_values' => [44500, 45200, 44800, 46100, 45500, 46700, 46300, 47200, 46800, 48100, 47500, 48600, 48000, 50000],
                'forecast_values' => [51500, 53000, 54000, 54500, 54200, 53800, 53000], // AVG +6.86% -> BUY NOW
            ],
            'bawang-merah-brebes' => [
                'name' => 'Bawang Merah Brebes',
                'category' => 'Bawang',
                'market' => 'Pasar Turi · Simulasi',
                'icon' => 'dashboard-onion.svg',
                'icon_tone' => 'onion',
                'unit' => 'kg',
                'chart' => 'dashboard-chart-onion.svg',
                'history_values' => [35500, 35800, 36000, 35900, 36100, 36000, 35800, 36000, 36200, 36000, 35900, 36100, 36000, 36000],
                'forecast_values' => [36100, 36200, 36300, 36200, 36100, 36200, 36300], // AVG +0.56% -> MONITOR
            ],
            'minyak-goreng-curah' => [
                'name' => 'Minyak Goreng Curah',
                'category' => 'Minyak Goreng',
                'market' => 'Pasar Pucang Anom · Simulasi',
                'icon' => 'dashboard-oil.svg',
                'icon_tone' => 'oil',
                'unit' => 'liter',
                'chart' => 'dashboard-chart-oil.svg',
                'history_values' => [15800, 15900, 16000, 16000, 16100, 16100, 16200, 16200, 16300, 16300, 16300, 16400, 16300, 16500],
                'forecast_values' => [16600, 16650, 16700, 16750, 16700, 16650, 16600], // AVG +1.0% -> MONITOR
            ],
            'daging-ayam-broiler' => [
                'name' => 'Daging Ayam Broiler',
                'category' => 'Ayam',
                'market' => 'Pasar Wonokromo · Simulasi',
                'icon' => 'dashboard-chicken.svg',
                'icon_tone' => 'chicken',
                'unit' => 'kg',
                'chart' => 'dashboard-chart-chicken.svg',
                'history_values' => [41500, 41200, 41000, 40800, 40500, 40200, 40000, 39800, 39700, 39600, 39500, 39500, 39500, 38000],
                'forecast_values' => [36500, 36000, 35500, 35200, 35500, 35800, 36000], // AVG -5.83% -> WAIT
            ],
            'telur-ayam-ras' => [
                'name' => 'Telur Ayam Ras',
                'category' => 'Telur',
                'market' => 'Pasar Kapasan · Simulasi',
                'icon' => 'dashboard-eggs.svg',
                'icon_tone' => 'eggs',
                'unit' => 'kg',
                'chart' => 'dashboard-chart-eggs.svg',
                'history_values' => [29500, 29400, 29200, 29000, 28900, 28800, 28600, 28500, 28400, 28300, 28200, 28100, 28000, 27500],
                'forecast_values' => [26400, 26000, 25800, 25700, 25800, 26000, 26100], // AVG -5.56% -> WAIT
            ],
        ];
    }
}
