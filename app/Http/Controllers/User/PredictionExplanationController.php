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

        return view('user.prediction-explanation', [
            'profile' => UserProfilePresenter::forUser($request->user()),
            'activeNav' => 'help',
            'detailCode' => $code,
            'commodity' => $commodity,
            'commodities' => $commodities,
            'evaluationMetrics' => [
                ['icon' => 'prediction-metric-error.svg', 'tag' => 'Evaluasi model', 'title' => 'Rata-rata Selisih Harga', 'value' => $metrics['mae'] ?? null, 'suffix' => '', 'description' => 'Perbedaan rata-rata antara estimasi dan harga pembanding pada data evaluasi.'],
                ['icon' => 'prediction-metric-trend.svg', 'tag' => 'Evaluasi model', 'title' => 'Ketepatan Arah Tren', 'value' => $metrics['trend_accuracy'] ?? null, 'suffix' => '%', 'description' => 'Seberapa sering arah naik, stabil, atau turun diperkirakan dengan tepat.'],
                ['icon' => 'prediction-metric-efficiency.svg', 'tag' => 'Evaluasi model', 'title' => 'Perbandingan Metode', 'value' => $metrics['baseline_comparison'] ?? null, 'suffix' => '', 'description' => 'Perbandingan dengan metode acuan menunggu hasil evaluasi yang disepakati.'],
            ],
            'comparisonMethods' => [
                ['name' => 'Tebakan / intuisi', 'description' => 'Nilai pembanding belum tersedia.'],
                ['name' => 'Rata-rata harga sebelumnya', 'description' => 'Nilai pembanding belum tersedia.'],
                ['name' => 'BeliPas', 'description' => 'Evaluasi belum tersedia dari tim model.'],
            ],
            'evaluationPeriod' => null,
        ]);
    }
}
