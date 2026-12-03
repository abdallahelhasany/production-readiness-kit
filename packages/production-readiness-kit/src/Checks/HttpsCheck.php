<?php

namespace Elhasany\ReadinessKit\Checks;

use Elhasany\ReadinessKit\Support\CheckResult;
use Illuminate\Support\Str;

final class HttpsCheck extends AbstractCheck
{
    public const WEIGHT = 8;

    public function id(): string
    {
        return 'https';
    }

    public function name(): string
    {
        return 'HTTPS is forced';
    }

    public function run(): CheckResult
    {
        $url = (string) config('app.url');

        if (! Str::startsWith($url, 'https://')) {
            return CheckResult::fail("APP_URL is \"{$url}\", not https.", 'Set APP_URL to your https:// address.');
        }

        if (! Str::startsWith(url('/'), 'https://')) {
            return CheckResult::warn(
                'APP_URL is https but generated URLs are not.',
                'Call URL::forceHttps() in AppServiceProvider::boot() for production.',
            );
        }

        return CheckResult::pass('APP_URL is https and generated URLs use https.');
    }
}
