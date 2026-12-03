<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Elhasany\ReadinessKit\Services\ResultStore;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

class ReportController extends Controller
{
    public function __invoke(ResultStore $store): View
    {
        Gate::authorize('view-readiness');

        $report = $store->load();

        return view('report', [
            'report' => $report,
            'generatedAt' => $report ? CarbonImmutable::parse($report['generated_at']) : null,
        ]);
    }
}
