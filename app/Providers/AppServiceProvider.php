<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        URL::forceHttps($this->app->isProduction());

        Gate::define('view-readiness', fn (?User $user): bool => config('demo.public_report') || $user !== null);
    }
}
