<?php

namespace Elhasany\ReadinessKit\Checks;

use Elhasany\ReadinessKit\Support\CheckResult;
use Illuminate\Support\Facades\Http;
use Throwable;

final class EnvFileExposureCheck extends AbstractCheck
{
    public const WEIGHT = 6;

    public function id(): string
    {
        return 'env_exposure';
    }

    public function name(): string
    {
        return '.env is not web-accessible';
    }

    public function run(): CheckResult
    {
        $public = realpath(public_path());

        if ($public !== false && $public === realpath(base_path())) {
            return CheckResult::fail('The web root is the project root, so .env can be downloaded.', 'Point the web server document root at the public/ directory.');
        }

        if ($public !== false) {
            foreach (scandir($public) ?: [] as $entry) {
                if ($entry === '.env' || str_starts_with($entry, '.env.')) {
                    return CheckResult::fail("Found {$entry} inside public/.", "Delete public/{$entry}.");
                }
            }
        }

        if (config('readiness.probes.env_over_http')) {
            $url = rtrim((string) config('app.url'), '/').'/.env';

            try {
                $response = Http::timeout(3)->get($url);
            } catch (Throwable) {
                return CheckResult::warn("Could not request {$url} to test exposure.", 'Check that APP_URL is reachable from this machine.');
            }

            if ($response->successful() && str_contains($response->body(), 'APP_KEY')) {
                return CheckResult::fail("{$url} serves the .env file.", 'Block dotfiles in the web server config and use public/ as the document root.');
            }
        }

        return CheckResult::pass('Document root is public/ and no .env file is inside it.');
    }
}
