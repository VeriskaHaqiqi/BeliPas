<?php

namespace App\Services\Admin;

use Illuminate\Support\Carbon;

final class ForecastHealthService
{
    // Diagnostics only. The shared provider remains authoritative for usable forecasts.
    public function status(): string
    {
        if (config('belipas.ml.mode') !== 'batch') {
            return 'Batch belum diaktifkan';
        }
        $path = config('belipas.ml.bundle_path');
        if (! is_string($path) || ! is_file($path)) {
            return 'Bundle tidak tersedia';
        }
        try {
            if (filesize($path) > 10 * 1024 * 1024) {
                return 'Bundle melebihi batas ukuran';
            }
            $bundle = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            if (($bundle['schema'] ?? null) !== 'belipas.forecast-bundle.v1' || ! is_array($bundle['series'] ?? null)) {
                return 'Struktur bundle tidak valid';
            }
            $generated = Carbon::parse($bundle['generated_at'] ?? throw new \RuntimeException);
            if ($generated->isAfter(now()->addMinutes(5))) {
                return 'Waktu bundle tidak valid';
            }
            if (($bundle['mode'] ?? null) === 'historical_replay') {
                return 'Historical replay (bukan live)';
            }
            if (($bundle['mode'] ?? null) !== 'live') {
                return 'Mode bundle tidak valid';
            }
            if ($generated->isBefore(now()->subSeconds(max(1, (int) config('belipas.ml.max_bundle_age_seconds'))))) {
                return 'Bundle stale / kedaluwarsa';
            }

            return 'Bundle terbaca; validitas setiap seri diperiksa provider';
        } catch (\Throwable) {
            return 'Bundle rusak atau metadata tidak valid';
        }
    }
}
