@extends('layouts.app')

@section('content')
    <h1>Readiness report</h1>
    <p class="lede">The result of the last <code>php artisan prod:check</code> run. This page is read-only.</p>

    @if ($report === null)
        <div class="empty">
            <h2>No check has been run yet</h2>
            <p>Run <code>php artisan prod:check</code> and reload this page.</p>
        </div>
    @else
        @php
            $tone = $report['score'] >= 80 ? 'ok' : ($report['score'] >= 50 ? 'warn' : 'danger');
        @endphp

        <div class="grid summary">
            <div class="card">
                <div class="stat-label">Readiness score</div>
                <div class="stat-value {{ $tone }}">{{ $report['score'] }}<small> / 100 &middot; grade {{ $report['grade'] }}</small></div>
                <div class="meter" role="img" aria-label="Score {{ $report['score'] }} out of 100"><span style="width: {{ $report['score'] }}%"></span></div>
            </div>
            <div class="card">
                <div class="stat-label">Passed</div>
                <div class="stat-value ok">{{ $report['summary']['pass'] }}</div>
            </div>
            <div class="card">
                <div class="stat-label">Warnings</div>
                <div class="stat-value warn">{{ $report['summary']['warn'] }}</div>
            </div>
            <div class="card">
                <div class="stat-label">Failed</div>
                <div class="stat-value danger">{{ $report['summary']['fail'] }}</div>
            </div>
        </div>

        <div class="card table-card">
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Status</th>
                            <th>Check</th>
                            <th>Result</th>
                            <th>Fix</th>
                            <th class="num">Points</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($report['checks'] as $check)
                            <tr>
                                <td><span class="badge {{ $check['status'] }}">{{ ucfirst($check['status']) }}</span></td>
                                <td>{{ $check['name'] }}</td>
                                <td>{{ $check['message'] }}</td>
                                <td class="hint">{{ $check['hint'] ?? '' }}</td>
                                <td class="num">{{ rtrim(rtrim(number_format($check['earned'], 1), '0'), '.') }} / {{ $check['weight'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <p class="meta">
            Environment: {{ $report['environment'] }} &middot;
            checked {{ $generatedAt->format('Y-m-d H:i') }} ({{ $generatedAt->diffForHumans() }}) &middot;
            a pass earns the full weight, a warning half, a failure nothing.
        </p>
    @endif
@endsection
