<?php

namespace App\Console\Commands;

use App\Models\PriceRecord;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use Throwable;

class RefreshMlForecasts extends Command
{
    protected $signature = 'ml:refresh {--historical-replay : Local/testing only} {--as-of= : YYYY-MM-DD reference date}';

    protected $description = 'Export recorded prices and atomically generate a validated forecast bundle';

    public function handle(): int
    {
        if (config('belipas.ml.mode') !== 'batch') {
            $this->error('Enable BELIPAS_ML_MODE=batch before running inference.');

            return self::FAILURE;
        }
        $replay = (bool) $this->option('historical-replay');
        if ($replay && (! app()->environment(['local', 'testing']) || ! config('belipas.ml.allow_historical_replay'))) {
            $this->error('Historical replay is permitted only in local/testing with BELIPAS_ML_ALLOW_REPLAY=true.');

            return self::FAILURE;
        }
        $asOf = $this->option('as-of') ?: now('Asia/Jakarta')->format('Y-m-d');
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $asOf);
        if (! $date || $date->format('Y-m-d') !== $asOf || $asOf > now('Asia/Jakarta')->format('Y-m-d')) {
            $this->error('Invalid reference date.');

            return self::FAILURE;
        }
        $training = config('belipas.ml.training_path');
        if (! is_string($training) || ! is_file($training.DIRECTORY_SEPARATOR.'release.json')) {
            $this->error('A versioned model release is required in BELIPAS_ML_TRAINING_PATH.');

            return self::FAILURE;
        }
        $directory = storage_path('app/private/forecasts');
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        // Separate unique input per run: concurrent invocations cannot mix their exports.
        $input = tempnam($directory, 'observed-');
        $handle = fopen($input, 'w');
        $rows = 0;
        try {
            fputcsv($handle, ['date', 'commodity_code', 'market_code', 'price', 'unit', 'source_name'], ',', '"', '');
            foreach (PriceRecord::query()->with(['commodity', 'market'])->whereDate('price_date', '<=', $asOf)
                ->whereHas('commodity', fn ($q) => $q->where('is_active', true))
                ->whereHas('market', fn ($q) => $q->where('is_active', true))->lazyById(1000) as $record) {
                if ($record->source_name !== 'PIHPS Bank Indonesia' || (float) $record->price <= 0) {
                    throw new \RuntimeException('Only positive recorded PIHPS prices are accepted by this release.');
                }
                fputcsv($handle, [$record->price_date->format('Y-m-d'), $record->commodity->code, $record->market->code,
                    $record->price, $record->commodity->unit, $record->source_name], ',', '"', '');
                $rows++;
            }
            fclose($handle);
            $handle = null;
            if ($rows === 0) {
                throw new \RuntimeException('No recorded observations to export.');
            }
            $arguments = [config('belipas.ml.python_binary'), base_path('ml/batch.py'), '--data', $input,
                '--training', $training, '--output', config('belipas.ml.bundle_path'), '--as-of', $asOf];
            if ($replay) {
                $arguments[] = '--historical-demo';
            }
            $result = Process::timeout(600)->run($arguments);
            if ($result->failed()) {
                $this->error($result->errorOutput() ?: $result->output());

                return self::FAILURE;
            }
            $this->info('Exported '.$rows.' recorded prices. '.$result->output());

            return self::SUCCESS;
        } catch (Throwable $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
            if (is_file($input)) {
                unlink($input);
            }
        }
    }
}
