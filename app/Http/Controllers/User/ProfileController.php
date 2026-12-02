<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\UpdatePasswordRequest;
use App\Http\Requests\User\UpdateProfileRequest;
use App\Services\UserMarketDataService;
use App\Services\UserProfilePresenter;
use App\Services\UserWatchlistService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

final class ProfileController extends Controller
{
    public function __invoke(Request $request): View
    {
        $commodities = UserMarketDataService::commodities();
        $trackedCodes = UserWatchlistService::trackedCodes($request->user(), $commodities);
        $trackedCommodities = array_values(array_filter(
            $commodities,
            fn (array $item): bool => in_array($item['id'], $trackedCodes, true),
        ));

        return view('user.profile', [
            'profile' => UserProfilePresenter::forUser($request->user()),
            'commodities' => $trackedCommodities,
            'activeNav' => 'profile',
            'detailCode' => $commodities[0]['id'] ?? 'cabai-rawit-merah',
        ]);
    }

    public function update(UpdateProfileRequest $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $user->name = trim($validated['owner_name']);
        $user->email = strtolower(trim($validated['email']));

        if (Schema::hasColumn('users', 'business_name')) {
            $user->business_name = trim($validated['business_name']);
        }

        if (Schema::hasColumn('users', 'phone')) {
            $phone = trim((string) ($validated['phone'] ?? ''));
            $user->phone = $phone !== '' ? $phone : null;
        }

        $user->save();

        $profile = UserProfilePresenter::forUser($user->fresh());
        $message = 'Perubahan profil berhasil disimpan.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'profile' => $profile,
            ]);
        }

        return back()->with('status', $message);
    }

    public function updatePassword(UpdatePasswordRequest $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $user->password = $request->validated('new_password');
        $user->save();

        $message = 'Password berhasil diperbarui.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message]);
        }

        return back()->with('password_status', $message);
    }
}
