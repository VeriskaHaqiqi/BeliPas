<?php

namespace App\Providers;

use App\Contracts\ForecastProviderInterface;
use App\Services\Ml\MockForecastProvider;
use App\Services\Ml\NullForecastProvider;
use App\Services\Ml\FileForecastProvider;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(FileForecastProvider::class);
        $this->app->bind(ForecastProviderInterface::class, function ($app) {
            if (config('belipas.ml.mode') === 'batch') {
                return $app->make(FileForecastProvider::class);
            }
            if (
                $app->environment(['local', 'testing'])
                && config('belipas.ml.mode') === 'mock'
            ) {
                return $app->make(MockForecastProvider::class);
            }

            return $app->make(NullForecastProvider::class);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
