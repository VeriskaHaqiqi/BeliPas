<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;

class AuthRedirectService
{
    /**
     * Resolve a safe redirect destination based on the user's role.
     */
    public function redirectFor(User $user, bool $useIntended = true): RedirectResponse
    {
        if ($user->role === 'admin') {
            $target = Route::has('admin.dashboard')
                ? route('admin.dashboard')
                : route('landing');

            return $useIntended
                ? redirect()->intended($target)
                : redirect()->to($target);
        }

        $target = route('user.dashboard');

        return $useIntended
            ? redirect()->intended($target)
            : redirect()->to($target);
    }
}
