<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\MlAdminDataService;
use Illuminate\View\View;

final class MlIntegrationController extends Controller
{
    public function forecasts(MlAdminDataService $data): View
    {
        return view('admin.ml.forecasts', ['rows' => $data->forecasts()]);
    }

    public function evaluations(MlAdminDataService $data): View
    {
        return view('admin.ml.evaluations', ['rows' => $data->evaluations()]);
    }

    public function recommendations(MlAdminDataService $data): View
    {
        return view('admin.ml.recommendations', $data->recommendations());
    }
}
