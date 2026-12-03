<?php

use Elhasany\ReadinessKit\Http\HealthController;
use Illuminate\Support\Facades\Route;

Route::middleware((array) config('readiness.health.middleware', []))
    ->get(config('readiness.health.path', 'health'), HealthController::class)
    ->name('readiness.health');
