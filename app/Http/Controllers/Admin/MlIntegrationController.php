<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MlRun;
use App\Services\Admin\ForecastHealthService;
use App\Services\Admin\MlAdminDataService;
use App\Services\Admin\ModelReleaseService;
use Illuminate\View\View;

final class MlIntegrationController extends Controller
{
    public function forecasts(MlAdminDataService $data): View
    {
        return view('admin.ml.forecasts', ['rows' => $data->forecasts(),
            'bundleStatus' => app(ForecastHealthService::class)->status(),
            'latestRun' => MlRun::latest('id')->first()]);
    }

    public function evaluations(MlAdminDataService $data): View
    {
        $releaseMetadata = null;
        $releaseError = null;
        try {
            $releaseMetadata = app(ModelReleaseService::class)->metadata();
        } catch (\Throwable) {
            $releaseError = 'Metadata release belum tersedia atau checksum tidak valid.';
        }

        return view('admin.ml.evaluations', ['rows' => $data->evaluations(),
            'releaseMetadata' => $releaseMetadata, 'releaseError' => $releaseError]);
    }

    public function recommendations(MlAdminDataService $data): View
    {
        return view('admin.ml.recommendations', $data->recommendations());
    }
}
