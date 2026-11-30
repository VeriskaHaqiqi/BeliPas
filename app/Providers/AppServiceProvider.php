<?php

namespace App\Providers;

use App\Contracts\ForecastProviderInterface;
use App\Services\Ml\NullForecastProvider;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(ForecastProviderInterface::class, NullForecastProvider::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
