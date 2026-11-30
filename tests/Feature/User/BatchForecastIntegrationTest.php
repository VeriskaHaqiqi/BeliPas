<?php

namespace Tests\Feature\User;

use App\Contracts\ForecastProviderInterface;
use App\Models\Commodity;
use App\Models\Market;
use App\Models\PriceRecord;
use App\Models\User;
use App\Services\Ml\FileForecastProvider;
use App\Services\Ml\NullForecastProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BatchForecastIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private string $path;

    private array $bundle;

    protected function setUp(): void
    {
        parent::setUp();
        $commodity = Commodity::create(['code' => 'TELUR_AYAM_RAS_SEGAR', 'name' => 'Telur Ayam Ras Segar', 'unit' => 'kg', 'is_active' => true]);
        $market = Market::create(['code' => 'JATIM_TRADISIONAL', 'name' => 'Pasar Tradisional Jawa Timur (Agregat)', 'province' => 'Jawa Timur', 'scope_type' => 'province', 'is_active' => true]);
        PriceRecord::create(['commodity_id' => $commodity->id, 'market_id' => $market->id, 'price_date' => '2026-11-27', 'price' => 23450, 'source_name' => 'PIHPS Bank Indonesia']);
        $this->path = storage_path('framework/testing-batch-'.bin2hex(random_bytes(8)).'.json');
        $this->bundle = [
            'schema' => 'belipas.forecast-bundle.v1', 'mode' => 'historical_replay', 'model_version' => 'fixture-test',
            'generated_at' => now()->toIso8601String(), 'source_sha256' => str_repeat('a', 64), 'release_sha256' => str_repeat('b', 64),
            'series' => [[
                'run_key' => 'fixture-historical-replay', 'commodity_code' => $commodity->code, 'market_code' => $market->code,
                'market_scope_type' => 'province', 'source_last_date' => '2026-11-27', 'current_price' => 23450,
                'unit' => 'kg', 'source_name' => 'PIHPS Bank Indonesia', 'model_version' => 'fixture-test',
                'generated_at' => now()->toIso8601String(), 'is_mock' => true, 'is_historical_replay' => true,
                'predictions' => array_map(fn ($h) => ['horizon' => $h, 'forecast_date' => (new \DateTimeImmutable('2026-11-27'))->modify('+'.$h.' days')->format('Y-m-d'), 'predicted_price' => 23450 + $h], range(1, 7)),
                'evaluation' => ['samples' => 50, 'test_start' => '2026-07-16', 'test_end' => '2026-11-27',
                    'methods' => array_fill_keys(['selected', 'xgboost', 'persistence', 'moving_average'], ['mae' => 1, 'rmse' => 2, 'mape_pct' => 0.1])],
            ]],
        ];
        config(['belipas.ml.mode' => 'batch', 'belipas.ml.bundle_path' => $this->path, 'belipas.ml.allow_historical_replay' => true]);
        $this->writeBundle();
    }

    protected function tearDown(): void
    {
        if (isset($this->path) && is_file($this->path)) {
            unlink($this->path);
        }
        parent::tearDown();
    }

    private function writeBundle(): void
    {
        file_put_contents($this->path, json_encode($this->bundle, JSON_THROW_ON_ERROR));
        $this->app->forgetInstance(FileForecastProvider::class);
    }

    public function test_real_batch_binding_labels_replay_on_all_pages_and_does_not_write_prices(): void
    {
        $provider = app(ForecastProviderInterface::class);
        $this->assertInstanceOf(FileForecastProvider::class, $provider);
        $this->assertCount(7, $provider->getForecast('TELUR_AYAM_RAS_SEGAR', 'JATIM_TRADISIONAL')['predictions']);
        $this->assertSame(1, $provider->getEvaluationMetrics('TELUR_AYAM_RAS_SEGAR')['mae']);
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);
        foreach (['/dashboard', '/komoditas/TELUR_AYAM_RAS_SEGAR', '/komoditas/TELUR_AYAM_RAS_SEGAR/prakiraan', '/rekomendasi'] as $url) {
            $this->actingAs($user)->get($url)->assertOk()->assertSee('REPLAY HISTORIS')->assertSee('23.450');
        }
        $this->assertDatabaseCount('price_records', 1);
    }

    public function test_replay_cannot_be_enabled_in_production_or_without_explicit_permission(): void
    {
        config(['belipas.ml.allow_historical_replay' => false]);
        $this->assertNull(app(ForecastProviderInterface::class)->getForecast('TELUR_AYAM_RAS_SEGAR', 'JATIM_TRADISIONAL'));
        config(['belipas.ml.allow_historical_replay' => true]);
        $this->app['env'] = 'production';
        $this->assertNull(app(ForecastProviderInterface::class)->getForecast('TELUR_AYAM_RAS_SEGAR', 'JATIM_TRADISIONAL'));
    }

    public function test_mismatched_market_scope_reference_unit_and_incomplete_horizons_are_rejected(): void
    {
        $this->assertNull(app(ForecastProviderInterface::class)->getForecast('TELUR_AYAM_RAS_SEGAR', 'PASAR_TURI'));
        $this->assertNull(app(ForecastProviderInterface::class)->getForecast('TELUR_AYAM_RAS_SEGAR'));
        $original = $this->bundle;
        foreach (['unit' => 'liter', 'market_scope_type' => 'market', 'current_price' => 1, 'source_name' => 'fixture', 'source_last_date' => '2026-11-26'] as $field => $value) {
            $this->bundle = $original;
            $this->bundle['series'][0][$field] = $value;
            $this->writeBundle();
            $this->assertNull(app(ForecastProviderInterface::class)->getForecast('TELUR_AYAM_RAS_SEGAR', 'JATIM_TRADISIONAL'), $field);
        }
        $this->bundle = $original;
        array_pop($this->bundle['series'][0]['predictions']);
        $this->writeBundle();
        $this->assertNull(app(ForecastProviderInterface::class)->getForecast('TELUR_AYAM_RAS_SEGAR', 'JATIM_TRADISIONAL'));
    }

    public function test_corrupt_duplicate_and_missing_bundles_fall_back_and_null_remains_default(): void
    {
        $this->bundle['series'][] = $this->bundle['series'][0];
        $this->writeBundle();
        $this->assertNull(app(ForecastProviderInterface::class)->getForecast('TELUR_AYAM_RAS_SEGAR', 'JATIM_TRADISIONAL'));
        file_put_contents($this->path, '{broken');
        $this->app->forgetInstance(FileForecastProvider::class);
        $this->assertNull(app(ForecastProviderInterface::class)->getForecast('TELUR_AYAM_RAS_SEGAR', 'JATIM_TRADISIONAL'));
        unlink($this->path);
        $this->app->forgetInstance(FileForecastProvider::class);
        $this->assertNull(app(ForecastProviderInterface::class)->getForecast('TELUR_AYAM_RAS_SEGAR', 'JATIM_TRADISIONAL'));
        config(['belipas.ml.mode' => 'unconfigured']);
        $this->assertInstanceOf(NullForecastProvider::class, app(ForecastProviderInterface::class));
    }

    public function test_refresh_command_blocks_replay_in_production_before_exporting_or_running_python(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('ml:refresh', ['--historical-replay' => true, '--as-of' => '2026-11-27'])->assertFailed();
        $this->assertDatabaseCount('price_records', 1);
    }

    public function test_live_bundle_works_in_production_and_rejects_expiry_or_changed_recorded_reference(): void
    {
        $date = now('Asia/Jakarta')->format('Y-m-d');
        PriceRecord::query()->update(['price_date' => $date]);
        $this->bundle['mode'] = 'live';
        $this->bundle['series'][0]['is_mock'] = false;
        $this->bundle['series'][0]['is_historical_replay'] = false;
        $this->bundle['series'][0]['source_last_date'] = $date;
        foreach ($this->bundle['series'][0]['predictions'] as &$row) {
            $row['forecast_date'] = (new \DateTimeImmutable($date))->modify('+'.$row['horizon'].' days')->format('Y-m-d');
        }
        unset($row);
        $this->writeBundle();
        $this->app['env'] = 'production';
        $this->assertCount(7, app(ForecastProviderInterface::class)->getForecast('TELUR_AYAM_RAS_SEGAR', 'JATIM_TRADISIONAL')['predictions']);
        $this->bundle['generated_at'] = now()->subDays(3)->toIso8601String();
        $this->writeBundle();
        $this->assertNull(app(ForecastProviderInterface::class)->getForecast('TELUR_AYAM_RAS_SEGAR', 'JATIM_TRADISIONAL'));
        $this->bundle['generated_at'] = now()->toIso8601String();
        $this->writeBundle();
        PriceRecord::query()->update(['price' => 23451]);
        $this->assertNull(app(ForecastProviderInterface::class)->getForecast('TELUR_AYAM_RAS_SEGAR', 'JATIM_TRADISIONAL'));
    }
}
