<?php

namespace App\Console\Commands;

use App\Models\MlRun;
use App\Models\PriceRecord;
use App\Services\Admin\ModelReleaseService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Throwable;

class RefreshMlForecasts extends Command
{
    protected $signature = 'ml:refresh {--historical-replay : Local/testing only} {--as-of= : YYYY-MM-DD reference date}';

    protected $description = 'Export recorded prices and atomically generate a validated forecast bundle';

    private ?string $failureSummary = null;

    private ?MlRun $currentRun = null;

    public function handle(): int
    {
        $lock = Cache::lock('belipas-ml-refresh', 900);
        if (! $lock->get()) {
            $this->error('Batch lain masih berjalan.');

            return self::FAILURE;
        }
        try {
            $this->failureSummary = null;
            $run = MlRun::create(['status' => 'running', 'reference_date' => null,
                'historical_replay' => (bool) $this->option('historical-replay')]);
            $this->currentRun = $run;
            $result = $this->executeBatch();
            $run->update(['status' => $result === self::SUCCESS ? 'success' : 'failed',
                'summary' => $result === self::SUCCESS ? 'Bundle diterbitkan oleh Python batch.' : ($this->failureSummary ?? 'Prasyarat batch tidak terpenuhi; periksa konfigurasi mode, release dan tanggal pada output perintah.'),
                'completed_at' => now()]);

            return $result;
        } catch (Throwable $error) {
            report($error);
            $this->currentRun?->update(['status' => 'failed', 'summary' => 'Kesalahan proses. Periksa log Laravel.', 'completed_at' => now()]);
            $this->error('Batch gagal; periksa log Laravel.');

            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }

    private function executeBatch(): int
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
        if (! $replay && $asOf !== now('Asia/Jakarta')->format('Y-m-d')) {
            $this->error('Live inference harus menggunakan tanggal hari ini.');

            return self::FAILURE;
        }
        $this->currentRun?->update(['reference_date' => $asOf]);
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
            $releases = app(ModelReleaseService::class);
            $release = $releases->read();
            fputcsv($handle, ['date', 'commodity_code', 'market_code', 'price', 'unit', 'source_name'], ',', '"', '');
            foreach (PriceRecord::query()->with(['commodity', 'market'])->whereDate('price_date', '<=', $asOf)
                ->whereHas('commodity', fn ($q) => $q->where('is_active', true))
                ->whereHas('market', fn ($q) => $q->where('is_active', true))->lazyById(1000) as $record) {
                $series = $releases->series($release, $record->commodity->code, $record->market->code);
                // Unrelated operational series must not prevent supported series from running.
                if (! $series) {
                    continue;
                }
                if ($record->source_name !== $series['source_name'] || $record->commodity->unit !== $series['unit']
                    || $record->market->scope_type !== $series['market_scope_type'] || (float) $record->price <= 0) {
                    throw new \RuntimeException('Recorded source, unit, scope or price differs from the model release.');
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
                $this->failureSummary = mb_substr($result->errorOutput() ?: $result->output(), 0, 2000);
                Log::error('ML batch failed', ['reason' => $result->errorOutput() ?: $result->output()]);
                $this->error($result->errorOutput() ?: $result->output());

                return self::FAILURE;
            }
            $this->info('Exported '.$rows.' recorded prices. '.$result->output());

            return self::SUCCESS;
        } catch (Throwable $error) {
            $this->failureSummary = mb_substr($error->getMessage(), 0, 2000);
            report($error);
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
