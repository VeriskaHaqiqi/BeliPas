<?php

namespace Tests\Feature\Admin;

use App\Contracts\ForecastProviderInterface;
use App\Models\Commodity;
use App\Models\Market;
use App\Models\PriceRecord;
use App\Models\User;
use App\Services\Ml\NullForecastProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use RuntimeException;
use Tests\TestCase;

class MlIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (($_ENV['DB_CONNECTION'] ?? $_SERVER['DB_CONNECTION'] ?? null) !== 'sqlite'
            || ($_ENV['DB_DATABASE'] ?? $_SERVER['DB_DATABASE'] ?? null) !== ':memory:'
            || ! empty($_ENV['DB_URL'] ?? $_SERVER['DB_URL'] ?? null)) {
            throw new RuntimeException('TEST DIBATALKAN: database harus SQLite in-memory.');
        }

        parent::setUp();
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new RuntimeException('TEST DIBATALKAN: koneksi Laravel bukan SQLite in-memory.');
        }
        Carbon::setTestNow('2026-12-02 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->role = 'admin';
        $user->is_active = true;
        $user->save();

        return $user;
    }

    private function series(): array
    {
        $commodity = Commodity::create(['code' => 'CABAI_UJI', 'name' => 'Cabai Uji', 'unit' => 'kg', 'is_active' => true]);
        $market = Market::create(['code' => 'JATIM_UJI', 'name' => 'Jawa Timur Uji', 'province' => 'Jawa Timur', 'scope_type' => 'province', 'is_active' => true]);
        PriceRecord::create([
            'commodity_id' => $commodity->id,
            'market_id' => $market->id,
            'price_date' => '2026-12-02',
            'price' => 100,
            'source_name' => 'PIHPS Bank Indonesia',
        ]);

        return [$commodity, $market];
    }

    public function test_admin_can_open_forecasting_and_regular_user_is_forbidden(): void
    {
        $this->series();
        $this->app->instance(ForecastProviderInterface::class, new NullForecastProvider());
        $this->actingAs($this->admin())->get(route('admin.ml.forecasts'))->assertOk()->assertSee('Belum tersedia');
        $this->actingAs(User::factory()->create())->get(route('admin.ml.forecasts'))->assertForbidden();
    }

    public function test_missing_forecast_and_evaluation_show_no_dummy_numbers(): void
    {
        [$commodity] = $this->series();
        $this->app->instance(ForecastProviderInterface::class, new NullForecastProvider());

        $this->actingAs($this->admin())->get(route('admin.ml.forecasts'))
            ->assertOk()->assertSee('Tidak ada angka forecast tervalidasi.')->assertDontSee('Rp110,00');
        $this->get(route('admin.ml.evaluations'))->assertOk()->assertSee('Evaluasi belum tersedia');
        $this->get(route('admin.ml.recommendations'))->assertOk()->assertSee('Belum tersedia')->assertDontSee('Rp110,00')->assertDontSee('10,00%');
    }

    public function test_valid_provider_data_drives_monitoring_evaluation_and_user_shared_recommendation(): void
    {
        [$commodity] = $this->series();
        $provider = new class($commodity->code) implements ForecastProviderInterface {
            public function __construct(private string $code) {}
            public function getForecast(string $commodityCode, ?string $marketCode = null): ?array
            {
                if ($commodityCode !== $this->code || $marketCode !== 'JATIM_UJI') return null;
                $predictions = [];
                for ($horizon = 1; $horizon <= 7; $horizon++) {
                    $predictions[] = ['horizon' => $horizon, 'forecast_date' => Carbon::parse('2026-12-02')->addDays($horizon)->toDateString(), 'predicted_price' => 110];
                }
                return ['run_key' => 'uji-run-1', 'commodity_code' => $commodityCode, 'market_code' => $marketCode,
                    'source_last_date' => '2026-12-02', 'current_price' => 100, 'model_version' => 'belipas-xgb-v3',
                    'generated_at' => '2026-12-02T03:00:00+00:00', 'is_mock' => false, 'is_historical_replay' => false,
                    'predictions' => $predictions];
            }
            public function getEvaluationMetrics(string $commodityCode): ?array
            {
                if ($commodityCode !== $this->code) return null;
                $method = ['mae' => 1.0, 'rmse' => 2.0, 'mape_pct' => 1.0, 'samples' => 20];
                return ['methods' => ['selected' => $method, 'xgboost' => $method, 'persistence' => $method, 'moving_average' => $method],
                    'test_start' => '2026-07-16', 'test_end' => '2026-11-27', 'samples' => 20,
                    'model_version' => 'belipas-xgb-v3', 'unit' => 'kg', 'market_code' => 'JATIM_UJI',
                    'mae' => 1.0, 'rmse' => 2.0, 'mape' => 1.0];
            }
        };
        $this->app->instance(ForecastProviderInterface::class, $provider);

        $this->actingAs($this->admin())->get(route('admin.ml.forecasts'))
            ->assertOk()->assertSee('Tervalidasi')->assertSee('belipas-xgb-v3')->assertSee('Rp110,00');
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('1 dari 1')->assertSee('belipas-xgb-v3');
        $this->get(route('admin.ml.evaluations'))->assertOk()->assertSee('1,00')->assertSee('2026-07-16');
        $this->get(route('admin.ml.recommendations'))->assertOk()->assertSee('BUY NOW')->assertSee('10,00%');
    }
}
