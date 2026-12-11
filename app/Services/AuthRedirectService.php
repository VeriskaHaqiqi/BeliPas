<?php

namespace App\Services;

use App\Http\Middleware\AdminPermission;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

            return redirect()->to($this->safeDestination($user, $target, $useIntended));
        }

        $target = route('user.dashboard');

        return redirect()->to($this->safeDestination($user, $target, $useIntended));
    }

    private function safeDestination(User $user, string $fallback, bool $useIntended): string
    {
        $intended = $useIntended ? session()->pull('url.intended') : null;
        if (! is_string($intended)) {
            return $fallback;
        }
        $origin = request()->getSchemeAndHttpHost();
        if (str_starts_with($intended, '/') && ! str_starts_with($intended, '//')) {
            $intended = $origin.$intended;
        }
        if (! str_starts_with($intended, $origin.'/')) {
            return $fallback;
        }
        try {
            $route = app('router')->getRoutes()->match(Request::create($intended, 'GET'));
            $prefix = $user->isAdmin() ? 'admin.' : 'user.';
            if (! str_starts_with((string) $route->getName(), $prefix)) {
                return $fallback;
            }
            foreach ($route->gatherMiddleware() as $middleware) {
                if (str_starts_with($middleware, AdminPermission::class.':')
                    && ! $user->canManageAdmin(substr($middleware, strlen(AdminPermission::class) + 1))) {
                    return $fallback;
                }
            }

            return $intended;
        } catch (\Throwable) {
            return $fallback;
        }
    }
}
