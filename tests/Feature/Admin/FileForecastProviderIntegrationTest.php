<?php

namespace Tests\Feature\Admin;

use App\Services\Ml\FileForecastProvider;
use App\Services\Ml\ForecastContractValidator;
use Illuminate\Support\Carbon;
use Tests\Support\ManualMlSqliteTestCase;

class FileForecastProviderIntegrationTest extends ManualMlSqliteTestCase
{
    private string $bundlePath;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 03:00:00', 'UTC');
        $this->bundlePath = tempnam(sys_get_temp_dir(), 'belipas-forecast-bundle-');
        config([
            'belipas.ml.mode' => 'batch',
            'belipas.ml.bundle_path' => $this->bundlePath,
            'belipas.ml.max_bundle_age_seconds' => 7200,
            'belipas.ml.allow_historical_replay' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        if (isset($this->bundlePath) && is_file($this->bundlePath)) {
            unlink($this->bundlePath);
        }
        parent::tearDown();
    }

    private function fixture(): array
    {
        return json_decode(file_get_contents(base_path('tests/Fixtures/ml/forecast-bundle.v1.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    private function writeBundle(array $bundle): void
    {
        file_put_contents($this->bundlePath, json_encode($bundle, JSON_THROW_ON_ERROR));
    }

    private function provider(): FileForecastProvider
    {
        return new FileForecastProvider(app(ForecastContractValidator::class));
    }

    private function assertUnavailable(array $bundle, string $commodity = 'CABAI_UJI', string $market = 'JATIM_UJI'): void
    {
        $this->writeBundle($bundle);
        $this->assertNull($this->provider()->getForecast($commodity, $market));
    }

    public function test_valid_bundle_matches_database_relations_and_returns_normalized_forecast(): void
    {
        $this->makeSeries();
        $this->writeBundle($this->fixture());

        $forecast = $this->provider()->getForecast('CABAI_UJI', 'JATIM_UJI');

        $this->assertNotNull($forecast);
        $this->assertSame('CABAI_UJI__JATIM_UJI-2026-12-02-belipas-xgb-v3', $forecast['run_key']);
        $this->assertSame('belipas-xgb-v3', $forecast['model_version']);
        $this->assertSame('2026-12-02', $forecast['source_last_date']);
        $this->assertSame(7, count($forecast['predictions']));
        $this->assertSame(101.0, $forecast['predictions'][0]['predicted_price']);
        $this->assertSame(107.0, $forecast['predictions'][6]['predicted_price']);
    }

    public function test_expired_bundle_is_unavailable(): void
    {
        $this->makeSeries();
        $bundle = $this->fixture();
        $bundle['generated_at'] = '2026-12-01T00:00:00+00:00';
        $this->assertUnavailable($bundle);
    }

    public function test_corrupt_json_is_unavailable(): void
    {
        $this->makeSeries();
        file_put_contents($this->bundlePath, '{broken json');

        $this->assertNull($this->provider()->getForecast('CABAI_UJI', 'JATIM_UJI'));
    }

    public function test_bundle_missing_requested_commodity_or_market_is_unavailable(): void
    {
        $this->makeSeries();
        $bundle = $this->fixture();
        $this->writeBundle($bundle);
        $this->assertNull($this->provider()->getForecast('KOMODITAS_LAIN', 'JATIM_UJI'));
        $this->assertNull($this->provider()->getForecast('CABAI_UJI', 'PASAR_LAIN'));
    }

    public function test_database_reference_price_date_unit_source_and_scope_must_match(): void
    {
        foreach ([
            'price' => fn ($record, $commodity, $market) => $record->update(['price' => 101]),
            'date' => fn ($record, $commodity, $market) => $record->update(['price_date' => '2026-12-01']),
            'unit' => fn ($record, $commodity, $market) => $commodity->update(['unit' => 'liter']),
            'source' => fn ($record, $commodity, $market) => $record->update(['source_name' => 'Sumber Lain']),
            'scope' => fn ($record, $commodity, $market) => $market->update(['scope_type' => 'market']),
        ] as $mutation) {
            [$commodity, $market, $record] = $this->makeSeries();
            $mutation($record, $commodity, $market);
            $this->assertUnavailable($this->fixture(), 'CABAI_UJI', 'JATIM_UJI');
            $record->delete();
            $commodity->delete();
            $market->delete();
        }
    }

    public function test_series_identity_model_flags_and_seven_horizon_contract_are_enforced(): void
    {
        $this->makeSeries();
        $bundle = $this->fixture();

        $case = $bundle;
        $case['series'][0]['commodity_code'] = 'KOMODITAS_LAIN';
        $this->assertUnavailable($case);

        $case = $bundle;
        $case['series'][0]['market_code'] = 'PASAR_LAIN';
        $this->assertUnavailable($case);

        $case = $bundle;
        $case['series'][0]['model_version'] = 'versi-lain';
        $this->assertUnavailable($case);

        $case = $bundle;
        $case['series'][0]['is_mock'] = true;
        $this->assertUnavailable($case);

        $case = $bundle;
        array_pop($case['series'][0]['predictions']);
        $this->assertUnavailable($case);

        $case = $bundle;
        $case['series'][0]['predictions'][0]['forecast_date'] = '2026-12-04';
        $this->assertUnavailable($case);
    }

    public function test_invalid_top_level_timestamp_checksum_and_source_date_are_unavailable(): void
    {
        $this->makeSeries();
        $bundle = $this->fixture();

        $case = $bundle;
        $case['generated_at'] = 'not-a-timestamp';
        $this->assertUnavailable($case);

        $case = $bundle;
        $case['source_sha256'] = 'not-a-sha256';
        $this->assertUnavailable($case);

        $case = $bundle;
        $case['release_sha256'] = 'not-a-sha256';
        $this->assertUnavailable($case);

        $case = $bundle;
        $case['series'][0]['source_last_date'] = '2026-02-30';
        $this->assertUnavailable($case);
    }

    public function test_historical_replay_is_rejected_in_production(): void
    {
        $this->makeSeries();
        $bundle = $this->fixture();
        $bundle['mode'] = 'historical_replay';
        $bundle['series'][0]['is_mock'] = true;
        $bundle['series'][0]['is_historical_replay'] = true;
        $this->writeBundle($bundle);
        $this->app->detectEnvironment(fn () => 'production');

        $this->assertNull($this->provider()->getForecast('CABAI_UJI', 'JATIM_UJI'));
    }

    public function test_missing_bundle_file_is_unavailable(): void
    {
        $this->makeSeries();
        unlink($this->bundlePath);

        $this->assertNull($this->provider()->getForecast('CABAI_UJI', 'JATIM_UJI'));
    }
}
