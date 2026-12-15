<?php

namespace App\Providers;

use App\Models\PersonalAccessToken;
use App\Support\RequestCache;
use Laravel\Sanctum\Sanctum;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        /* request-scoped memoization: flushed after every request and between queue jobs */
        $this->app->scoped(RequestCache::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        /* Sanctum token model with throttled last_used_at writes (see the model for details) */
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
    }
}
