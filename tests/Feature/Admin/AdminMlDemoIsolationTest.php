<?php

namespace Tests\Feature\Admin;

use App\Services\Ml\FileForecastProvider;
use App\Services\Ml\ForecastContractValidator;
use App\Services\UserMarketDataService;
use Illuminate\Support\Carbon;
use Tests\Support\ManualMlSqliteTestCase;

class AdminMlDemoIsolationTest extends ManualMlSqliteTestCase
{
    private string $bundlePath;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 03:00:00', 'UTC');
        $this->bundlePath = tempnam(sys_get_temp_dir(), 'belipas-admin-ml-');
        config([
            'belipas.ml.mode' => 'unconfigured',
            'belipas.ml.bundle_path' => $this->bundlePath,
            'belipas.ml.max_bundle_age_seconds' => 7200,
            'belipas.ml.allow_historical_replay' => false,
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

    private function enableValidBundle(): void
    {
        $bundle = json_decode(file_get_contents(base_path('tests/Fixtures/ml/forecast-bundle.v1.json')), true, 512, JSON_THROW_ON_ERROR);
        file_put_contents($this->bundlePath, json_encode($bundle, JSON_THROW_ON_ERROR));
        config(['belipas.ml.mode' => 'batch']);
        $this->app->instance(FileForecastProvider::class, new FileForecastProvider(app(ForecastContractValidator::class)));
    }

    public function test_database_recommendations_are_displayed_from_the_shared_file_provider(): void
    {
        $this->makeSeries();
        $this->enableValidBundle();

        $userData = UserMarketDataService::recommendations();
        $this->assertSame('database', $userData['data_source']);
        $this->assertTrue($userData['items'][0]['recommendation_available']);

        $this->actingAs($this->makeAdmin())
            ->get(route('admin.ml.recommendations'))
            ->assertOk()
            ->assertSee('Cabai Uji Operasional')
            ->assertSee('MONITOR')
            ->assertSee('Rp104,00')
            ->assertDontSee('Cabai Rawit Merah');
    }

    public function test_demo_recommendations_never_appear_on_admin_dashboard_or_engine_page(): void
    {
        $userData = UserMarketDataService::recommendations();
        $this->assertSame('demo', $userData['data_source']);

        $this->actingAs($this->makeAdmin())
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Belum ada katalog operasional')
            ->assertDontSee('Cabai Rawit Merah')
            ->assertDontSee('Rp50.000')
            ->assertDontSee('BUY NOW:');

        $this->get(route('admin.ml.recommendations'))
            ->assertOk()
            ->assertSee('Rekomendasi data operasional belum tersedia.')
            ->assertDontSee('Cabai Rawit Merah')
            ->assertDontSee('Rp50.000')
            ->assertDontSee('BUY NOW');
    }

    public function test_empty_database_catalog_keeps_admin_recommendations_unavailable(): void
    {
        $this->actingAs($this->makeAdmin())
            ->get(route('admin.ml.recommendations'))
            ->assertOk()
            ->assertSee('Rekomendasi data operasional belum tersedia.')
            ->assertDontSee('Cabai Rawit Merah');
    }
}
