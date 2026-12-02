<?php

namespace Tests\Feature\User;

use App\Contracts\ForecastProviderInterface;
use App\Models\Commodity;
use App\Models\Market;
use App\Models\PriceRecord;
use App\Models\User;
use App\Services\Ml\MockForecastProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class ForecastAndRecommendationIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Commodity $cabai;

    private Market $market;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'role' => 'user',
            'is_active' => true,
        ]);

        $this->cabai = Commodity::create([
            'code' => 'CABAI_RAWIT',
            'name' => 'Cabai Rawit Merah',
            'unit' => 'kg',
            'is_active' => true,
        ]);

        $this->market = Market::create([
            'code' => 'PASAR_TURI',
            'name' => 'Pasar Turi',
            'city' => 'Surabaya',
            'province' => 'Jawa Timur',
            'scope_type' => 'market',
            'is_active' => true,
        ]);

        PriceRecord::create([
            'commodity_id' => $this->cabai->id,
            'market_id' => $this->market->id,
            'price_date' => '2026-11-29',
            'price' => 48000,
            'source_name' => 'Panel Harga Pangan',
        ]);
        PriceRecord::create([
            'commodity_id' => $this->cabai->id,
            'market_id' => $this->market->id,
            'price_date' => '2026-11-30',
            'price' => 50000,
            'source_name' => 'Panel Harga Pangan',
        ]);
    }

    public function test_default_null_provider_renders_empty_forecast_and_no_fake_metrics(): void
    {
        $this->actingAs($this->user)
            ->get('/dashboard')
            ->assertStatus(200)
            ->assertSee('DATA AKTUAL')
            ->assertSee('BELUM TERSEDIA');

        $this->actingAs($this->user)
            ->get('/komoditas/CABAI_RAWIT')
            ->assertStatus(200)
            ->assertSee('Proyeksi belum tersedia');

        $this->actingAs($this->user)
            ->get('/komoditas/CABAI_RAWIT/prakiraan')
            ->assertStatus(200)
            ->assertSee('Prakiraan belum tersedia')
            ->assertSee('Belum ada rincian prakiraan');

        $this->actingAs($this->user)
            ->get('/rekomendasi')
            ->assertStatus(200)
            ->assertSee('Belum tersedia');

        $this->actingAs($this->user)
            ->get('/bantuan/prediksi/CABAI_RAWIT')
            ->assertStatus(200)
            ->assertSee('Belum tersedia');
    }

    public function test_mock_provider_integrates_forecast_signals_and_labels_across_all_user_pages(): void
    {
        $this->app->bind(ForecastProviderInterface::class, MockForecastProvider::class);

        $this->actingAs($this->user)
            ->get('/dashboard')
            ->assertStatus(200)
            ->assertSee('DATA SIMULASI')
            ->assertSee('BUY NOW');

        $this->actingAs($this->user)
            ->get('/komoditas/CABAI_RAWIT')
            ->assertStatus(200)
            ->assertSee('DATA SIMULASI')
            ->assertSee('BUY NOW')
            ->assertSee('Rp51.500/kg');

        $this->actingAs($this->user)
            ->get('/komoditas/CABAI_RAWIT/prakiraan')
            ->assertStatus(200)
            ->assertSee('DATA SIMULASI')
            ->assertSee('Rincian Proyeksi 7 Hari Mendatang')
            ->assertSee('54.200');

        $this->actingAs($this->user)
            ->get('/rekomendasi')
            ->assertStatus(200)
            ->assertSee('DATA SIMULASI')
            ->assertSee('BUY NOW');

        $this->actingAs($this->user)
            ->get('/bantuan/prediksi/CABAI_RAWIT')
            ->assertStatus(200)
            ->assertSee('DATA SIMULASI')
            ->assertSee('Belum tersedia'); // Evaluation metrics remain unavailable
    }

    public function test_configurable_threshold_changes_recommendation_signal_dynamically(): void
    {
        $this->app->bind(ForecastProviderInterface::class, MockForecastProvider::class);

        // MockForecastProvider avg is ~53,285 vs 50,000 (+6.57%). With tau=10%, signal becomes MONITOR.
        config(['belipas.recommendation.threshold_percent' => 10.0]);

        $this->actingAs($this->user)
            ->get('/rekomendasi')
            ->assertStatus(200)
            ->assertSee('MONITOR');
    }

    public function test_incomplete_forecast_or_provider_error_falls_back_safely_to_empty_state(): void
    {
        $this->app->bind(ForecastProviderInterface::class, fn () => new class implements ForecastProviderInterface {
            public function getForecast(string $commodityCode, ?string $marketCode = null): ?array
            {
                if ($commodityCode === 'CABAI_RAWIT') {
                    // Incomplete 2-horizon payload
                    return [
                        'run_key' => 'broken',
                        'commodity_code' => $commodityCode,
                        'market_code' => 'PASAR_TURI',
                        'source_last_date' => '2026-11-30',
                        'current_price' => 50000,
                        'model_version' => 'v1',
                        'generated_at' => '2026-11-30T08:00:00+07:00',
                        'predictions' => [
                            ['horizon' => 1, 'forecast_date' => '2026-12-01', 'predicted_price' => 51000],
                            ['horizon' => 2, 'forecast_date' => '2026-12-02', 'predicted_price' => 52000],
                        ],
                    ];
                }

                throw new RuntimeException('ML service timeout');
            }

            public function getEvaluationMetrics(string $commodityCode): ?array
            {
                throw new RuntimeException('Metrics unavailable');
            }
        });

        $this->actingAs($this->user)
            ->get('/komoditas/CABAI_RAWIT/prakiraan')
            ->assertStatus(200)
            ->assertSee('Prakiraan belum tersedia');

        $this->actingAs($this->user)
            ->get('/bantuan/prediksi/CABAI_RAWIT')
            ->assertStatus(200)
            ->assertSee('Belum tersedia');
    }

    public function test_local_seeder_source_name_is_labeled_as_test_data_not_production(): void
    {
        PriceRecord::where('commodity_id', $this->cabai->id)->update([
            'source_name' => 'DATA PENGUJIAN LOKAL',
        ]);

        $this->actingAs($this->user)
            ->get('/dashboard')
            ->assertStatus(200)
            ->assertSee('DATA UJI LOKAL')
            ->assertDontSee('DATA AKTUAL');
    }

    public function test_demo_fallback_provides_consistent_charts_and_recommendations_for_all_commodities(): void
    {
        // Remove live commodities to trigger UserDashboardDemoData simulation fallback
        PriceRecord::query()->delete();
        Commodity::query()->delete();

        $this->actingAs($this->user)
            ->get('/komoditas/bawang-merah-brebes')
            ->assertStatus(200)
            ->assertSee('MONITOR')
            ->assertSee('DATA SIMULASI')
            ->assertDontSee('Grafik belum tersedia')
            ->assertDontSee('Proyeksi belum tersedia');

        $this->actingAs($this->user)
            ->get('/komoditas/bawang-merah-brebes/prakiraan?horizon=3')
            ->assertStatus(200)
            ->assertSee('MONITOR')
            ->assertSee('3 hari');

        $this->actingAs($this->user)
            ->get('/rekomendasi')
            ->assertStatus(200)
            ->assertSee('Bawang Merah Brebes')
            ->assertSee('MONITOR')
            ->assertDontSee('Forecast harga 1–7 hari belum tersedia');
    }
}
