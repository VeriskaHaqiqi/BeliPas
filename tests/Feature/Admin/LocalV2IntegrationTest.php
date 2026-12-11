<?php

namespace Tests\Feature\Admin;

use App\Contracts\ForecastProviderInterface;
use App\Models\Commodity;
use App\Models\Market;
use App\Models\User;
use App\Services\Admin\MlAdminDataService;
use App\Services\Admin\ModelReleaseService;
use App\Services\Ml\FileForecastProvider;
use App\Services\UserMarketDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class LocalV2IntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_v2_csv_through_real_python_batch_and_shared_admin_user_provider(): void
    {
        $path = storage_path('app/private/local-v2-input.json');
        if (! is_file($path)) {
            $this->markTestSkipped('Private v2 files are optional and never committed. See docs/V2_LOCAL.md.');
        }
        $this->withoutVite();
        $input = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $bundlePath = storage_path('framework/testing/v2-bundle-'.bin2hex(random_bytes(6)).'.json');
        config(['belipas.ml.mode' => 'batch', 'belipas.ml.training_path' => $input['release'],
            'belipas.ml.python_binary' => $input['python'], 'belipas.ml.bundle_path' => $bundlePath,
            'belipas.ml.allow_historical_replay' => true]);
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $release = app(ModelReleaseService::class)->read();
        foreach ($release['series'] as $series) {
            Commodity::firstOrCreate(['code' => $series['commodity_code']], ['name' => str_replace('_', ' ', $series['commodity_code']), 'unit' => $series['unit'], 'is_active' => true]);
            Market::firstOrCreate(['code' => $series['market_code']], ['name' => 'Pasar Tradisional Jawa Timur (Agregat)', 'province' => 'Jawa Timur', 'scope_type' => $series['market_scope_type'], 'is_active' => true]);
        }
        $admin = User::factory()->create(['role' => 'admin', 'admin_role' => 'super', 'is_active' => true]);
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $csv = new UploadedFile($input['csv'], 'observed_v2.csv', 'text/csv', null, true);
        $this->actingAs($admin)->post(route('admin.prices.import'), ['csv' => $csv])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('data_imports', ['status' => 'success', 'inserted_rows' => 7140, 'uploaded_by' => $admin->id]);
        $this->assertDatabaseCount('price_records', 7140);
        try {
            $this->artisan('ml:refresh', ['--historical-replay' => true, '--as-of' => '2026-11-27'])->assertSuccessful();
            $this->app->forgetInstance(FileForecastProvider::class);
            $bundle = json_decode(file_get_contents($bundlePath), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame('belipas-xgb-v2', $bundle['model_version']);
            $this->assertSame('historical_replay', $bundle['mode']);
            $this->assertCount(7, $bundle['series']);
            $provider = app(ForecastProviderInterface::class);
            foreach ($bundle['series'] as $series) {
                $forecast = $provider->getForecast($series['commodity_code'], $series['market_code']);
                $this->assertNotNull($forecast);
                $this->assertCount(7, $forecast['predictions']);
                $this->assertTrue($forecast['is_historical_replay']);
                $this->assertNotNull($provider->getEvaluationMetrics($series['commodity_code']));
            }
            $adminData = app(MlAdminDataService::class)->recommendations();
            $userData = UserMarketDataService::recommendations();
            $this->assertSame($userData['counts'], $adminData['counts']);
            $this->assertCount(7, array_filter($adminData['items'], fn ($item) => $item['recommendation_available']));
            foreach ($adminData['items'] as $item) {
                $userItem = collect($userData['items'])->firstWhere('id', $item['id']);
                $this->assertSame($userItem['recommendation'], $item['recommendation']);
                $this->assertSame($userItem['expected_change_percent'], $item['expected_change_percent']);
            }
            foreach (['admin.dashboard', 'admin.ml.forecasts', 'admin.ml.evaluations', 'admin.ml.recommendations', 'admin.prices.index', 'admin.audit.index'] as $route) {
                $this->actingAs($admin)->get(route($route))->assertOk();
            }
            $this->get(route('admin.ml.recommendations'))->assertSee('REPLAY HISTORIS');
            foreach (['/dashboard', '/rekomendasi', '/komoditas/CABAI_RAWIT_MERAH', '/komoditas/CABAI_RAWIT_MERAH/prakiraan'] as $url) {
                $this->actingAs($user)->get($url)->assertOk()->assertSee('REPLAY HISTORIS');
            }
            $this->assertDatabaseCount('price_records', 7140);
            $before = hash_file('sha256', $bundlePath);
            $this->artisan('ml:refresh')->assertFailed();
            $this->assertSame($before, hash_file('sha256', $bundlePath));
            $this->assertDatabaseHas('ml_runs', ['status' => 'failed', 'historical_replay' => false]);
            $this->assertDatabaseCount('price_records', 7140);
            // Replay cannot be presented as live on a production deployment.
            $this->app['env'] = 'production';
            $this->app->forgetInstance(FileForecastProvider::class);
            $this->assertNull(app(ForecastProviderInterface::class)->getForecast('CABAI_RAWIT_MERAH', 'JATIM_TRADISIONAL'));
        } finally {
            if (is_file($bundlePath)) {
                unlink($bundlePath);
            }
        }
    }
}
