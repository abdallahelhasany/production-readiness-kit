<?php

namespace Elhasany\ReadinessKit\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class HealthController
{
    public function __invoke(HealthRequest $request): JsonResponse
    {
        $body = ['status' => 'ok', 'timestamp' => Carbon::now()->toIso8601String()];
        $status = 200;

        if ($request->boolean('deep')) {
            $body['checks'] = [
                'database' => $this->probe(fn () => DB::select('select 1')),
                'cache' => $this->probe(function () {
                    $key = 'readiness:health:'.Str::random(8);
                    $value = Str::random(12);
                    Cache::put($key, $value, 10);

                    if (Cache::pull($key) !== $value) {
                        throw new \RuntimeException('cache round trip failed');
                    }
                }),
            ];

            if (in_array(false, array_column($body['checks'], 'ok'), true)) {
                $body['status'] = 'unhealthy';
                $status = 503;
            }
        }

        return response()->json($body, $status, ['Cache-Control' => 'no-store']);
    }

    /** @return array{ok: bool, latency_ms: float} */
    private function probe(callable $callback): array
    {
        $start = hrtime(true);

        try {
            $callback();
            $ok = true;
        } catch (Throwable) {
            $ok = false;
        }

        return ['ok' => $ok, 'latency_ms' => round((hrtime(true) - $start) / 1e6, 2)];
    }
}
