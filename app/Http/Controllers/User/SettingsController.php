<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\UserMarketDataService;
use App\Services\UserProfilePresenter;
use App\Services\UserWatchlistService;
use App\Http\Requests\User\UpdateSettingsRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

final class SettingsController extends Controller
{
    public function __invoke(Request $request): View
    {
        $commodities = UserMarketDataService::commodities();
        $initialTrackedIds = UserWatchlistService::trackedCodes($request->user(), $commodities);

        return view('user.settings', [
            'profile' => UserProfilePresenter::forUser($request->user()),
            'activeNav' => 'settings',
            'commodities' => $commodities,
            'initialTrackedIds' => $initialTrackedIds,
            'watchlistPersisted' => UserWatchlistService::isBackedByDatabase(),
            'horizonPersisted' => Schema::hasColumn('users', 'forecast_horizon'),
            'forecastHorizon' => in_array((int) $request->user()->forecast_horizon, [3, 7], true)
                ? (int) $request->user()->forecast_horizon
                : 3,
            'detailCode' => $commodities[0]['id'] ?? 'cabai-rawit-merah',
        ]);
    }

    public function update(UpdateSettingsRequest $request): JsonResponse|RedirectResponse
    {
        if (! Schema::hasColumn('users', 'forecast_horizon')) {
            $message = 'Penyimpanan jangka waktu belum tersedia pada database aktif.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 503)
                : back()->withErrors(['forecast_horizon' => $message]);
        }

        $request->user()->forecast_horizon = $request->validated('forecast_horizon');
        $request->user()->save();
        $message = 'Jangka waktu perkiraan berhasil disimpan.';

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'forecast_horizon' => (int) $request->user()->forecast_horizon])
            : back()->with('status', $message);
    }
}
