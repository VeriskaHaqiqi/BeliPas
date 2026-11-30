<?php

namespace App\Services;

class RecommendationService
{
    /**
     * Evaluate purchase recommendation signal from current price and 1-7 day forecasts.
     *
     * Formula (Bab III):
     *   AverageForecast_1_7 = AVG(predicted_price for horizon 1..7)
     *   ExpectedChangePercent = ((AverageForecast_1_7 - CurrentPrice) / CurrentPrice) * 100
     *
     * @param  array<int, float|int|string>  $forecastPrices
     * @return array<string, mixed>
     */
    public function evaluate(float $currentPrice, array $forecastPrices, ?float $thresholdPercent = null): array
    {
        $tau = max(0.0, $thresholdPercent ?? (float) config('belipas.recommendation.threshold_percent', 5.0));
        $requiredHorizons = (int) config('belipas.recommendation.required_horizons', 7);

        if ($currentPrice <= 0 || count($forecastPrices) !== $requiredHorizons) {
            return $this->unavailable($currentPrice, $tau, 'Data harga atau forecast 1–7 hari belum lengkap.');
        }

        $numericValues = [];
        foreach ($forecastPrices as $value) {
            if (! is_numeric($value) || (float) $value <= 0) {
                return $this->unavailable($currentPrice, $tau, 'Nilai forecast tidak valid atau bernilai nol.');
            }
            $numericValues[] = (float) $value;
        }

        $averageForecast = array_sum($numericValues) / $requiredHorizons;
        $expectedChangePercent = (($averageForecast - $currentPrice) / $currentPrice) * 100;

        if ($expectedChangePercent >= $tau) {
            $signal = 'BUY NOW';
            $signalCode = 'buy_now';
            $reason = 'Rata-rata prakiraan 1–7 hari diperkirakan naik '.number_format($expectedChangePercent, 1, ',', '.').'% dari harga saat ini. Pertimbangkan membeli lebih awal sesuai kebutuhan.';
        } elseif ($expectedChangePercent <= -$tau) {
            $signal = 'WAIT';
            $signalCode = 'wait';
            $reason = 'Rata-rata prakiraan 1–7 hari diperkirakan turun '.number_format(abs($expectedChangePercent), 1, ',', '.').'% dari harga saat ini. Pertimbangkan menunda jika stok masih cukup.';
        } else {
            $signal = 'MONITOR';
            $signalCode = 'monitor';
            $reason = 'Perubahan rata-rata prakiraan 1–7 hari masih berada dalam rentang ±'.number_format($tau, 1, ',', '.').'%. Pantau pembaruan harga dan beli sesuai kebutuhan.';
        }

        return [
            'available' => true,
            'signal' => $signal,
            'signal_code' => $signalCode,
            'current_price' => round($currentPrice, 2),
            'average_forecast' => round($averageForecast, 2),
            'expected_change_percent' => round($expectedChangePercent, 4),
            'threshold_percent' => $tau,
            'reason' => $reason,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function unavailable(float $currentPrice, float $tau, string $reason): array
    {
        return [
            'available' => false,
            'signal' => null,
            'signal_code' => null,
            'current_price' => $currentPrice > 0 ? round($currentPrice, 2) : null,
            'average_forecast' => null,
            'expected_change_percent' => null,
            'threshold_percent' => $tau,
            'reason' => $reason,
        ];
    }
}
