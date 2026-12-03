<?php

namespace Elhasany\ReadinessKit\Checks;

use Elhasany\ReadinessKit\Support\CheckResult;

final class SessionCookieCheck extends AbstractCheck
{
    public const WEIGHT = 6;

    public function id(): string
    {
        return 'session_cookie';
    }

    public function name(): string
    {
        return 'Session cookies are secure and http_only';
    }

    public function run(): CheckResult
    {
        if (config('session.secure') !== true) {
            return CheckResult::fail('The session cookie can travel over plain http.', 'Set SESSION_SECURE_COOKIE=true in .env.');
        }

        if (config('session.http_only') !== true) {
            return CheckResult::fail('The session cookie is readable by JavaScript.', 'Set SESSION_HTTP_ONLY=true in .env.');
        }

        $sameSite = config('session.same_site');

        if ($sameSite === null || strtolower((string) $sameSite) === 'none') {
            return CheckResult::warn('The session cookie has no SameSite protection.', 'Set SESSION_SAME_SITE=lax in .env.');
        }

        return CheckResult::pass("Cookie is secure, http_only and SameSite={$sameSite}.");
    }
}
