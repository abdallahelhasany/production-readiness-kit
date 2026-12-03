<?php

namespace Elhasany\ReadinessKit\Checks;

use Elhasany\ReadinessKit\Support\CheckResult;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Str;

final class AppKeyCheck extends AbstractCheck
{
    public const WEIGHT = 10;

    public function id(): string
    {
        return 'app_key';
    }

    public function name(): string
    {
        return 'APP_KEY is set and valid';
    }

    public function run(): CheckResult
    {
        $key = (string) config('app.key');

        if ($key === '') {
            return CheckResult::fail('APP_KEY is empty.', 'Run php artisan key:generate --force.');
        }

        if (Str::startsWith($key, 'base64:')) {
            $key = base64_decode(Str::after($key, 'base64:'), true) ?: '';
        }

        if (! Encrypter::supported($key, (string) config('app.cipher'))) {
            return CheckResult::fail('APP_KEY has the wrong length for the configured cipher.', 'Run php artisan key:generate --force.');
        }

        return CheckResult::pass('APP_KEY is set and matches the cipher.');
    }
}
