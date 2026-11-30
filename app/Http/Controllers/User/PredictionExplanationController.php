<?php

namespace App\Http\Controllers\User;

use App\Contracts\ForecastProviderInterface;
use App\Http\Controllers\Controller;
use App\Services\UserMarketDataService;
use App\Services\UserProfilePresenter;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

final class PredictionExplanationController extends Controller
{
    public function __invoke(Request $request, ?string $code = null): View
    {
        $commodities = UserMarketDataService::commodities();
        $code ??= ($commodities[0]['id'] ?? 'cabai-rawit-merah');
        $commodity = UserMarketDataService::detail($code);

        abort_unless($commodity, 404);

        $metrics = null;
        try {
            $metrics = app(ForecastProviderInterface::class)->getEvaluationMetrics($commodity['id']);
        } catch (Throwable) {
            $metrics = null;
        }

        $unit = $metrics['unit'] ?? $commodity['unit'];
        $money = fn ($value) => $value === null ? null : 'Rp'.number_format((float) $value, 2, ',', '.').'/'.$unit;
        $comparisonMethods = [];
        foreach (['persistence' => 'Harga terakhir', 'moving_average' => 'Moving average 7 hari', 'xgboost' => 'XGBoost', 'selected' => 'BeliPas (pilihan validasi)'] as $key => $label) {
            $values = $metrics['methods'][$key] ?? null;
            $comparisonMethods[] = ['name' => $label, 'description' => $key === 'selected' ? 'Strategi dipilih dari MAE validasi, sebelum pengujian holdout.' : 'Dievaluasi pada sampel holdout yang sama.',
                'value' => $values ? 'MAE '.$money($values['mae']).' · MAPE '.number_format($values['mape_pct'], 2, ',', '.').'%' : null,
                'is_selected' => $key === 'selected'];
        }

        return view('user.prediction-explanation', [
            'profile' => UserProfilePresenter::forUser($request->user()),
            'activeNav' => 'help',
            'detailCode' => $code,
            'commodity' => $commodity,
            'commodities' => $commodities,
            'evaluationMetrics' => [
                ['icon' => 'prediction-metric-error.svg', 'tag' => 'Evaluasi holdout', 'title' => 'Rata-rata Selisih Harga (MAE)', 'value' => $money($metrics['mae'] ?? null), 'suffix' => '', 'description' => 'Rata-rata selisih absolut antara prediksi dan harga tercatat pada periode uji.'],
                ['icon' => 'prediction-metric-trend.svg', 'tag' => 'Evaluasi holdout', 'title' => 'Akar Rata-rata Kuadrat Galat (RMSE)', 'value' => $money($metrics['rmse'] ?? null), 'suffix' => '', 'description' => 'Galat dalam satuan harga, dengan penalti lebih besar untuk kesalahan besar.'],
                ['icon' => 'prediction-metric-efficiency.svg', 'tag' => 'Evaluasi holdout', 'title' => 'Rata-rata Galat Persentase (MAPE)', 'value' => isset($metrics['mape']) ? number_format($metrics['mape'], 2, ',', '.') : null, 'suffix' => '%', 'description' => 'Persentase galat absolut rata-rata; lebih rendah berarti galat lebih kecil.'],
            ],
            'comparisonMethods' => $comparisonMethods,
            'evaluationPeriod' => $metrics ? ['start' => $metrics['test_start'], 'end' => $metrics['test_end'], 'samples' => $metrics['samples']] : null,
            'modelVersion' => $metrics['model_version'] ?? null,
        ]);
    }
}
