<?php

use Elhasany\ReadinessKit\Checks;

return [

    /*
    |--------------------------------------------------------------------------
    | Checks
    |--------------------------------------------------------------------------
    | Every class must implement Elhasany\ReadinessKit\Contracts\Check. Remove
    | one to skip it, or append your own. Checks run in this order.
    */
    'checks' => [
        Checks\AppDebugCheck::class,
        Checks\AppKeyCheck::class,
        Checks\AppEnvCheck::class,
        Checks\HttpsCheck::class,
        Checks\SessionCookieCheck::class,
        Checks\DatabaseCheck::class,
        Checks\MigrationsCheck::class,
        Checks\CacheDriverCheck::class,
        Checks\QueueDriverCheck::class,
        Checks\QueueHeartbeatCheck::class,
        Checks\WritablePathsCheck::class,
        Checks\EnvFileExposureCheck::class,
        Checks\MailTransportCheck::class,
        Checks\SchedulerCheck::class,
        Checks\DiskSpaceCheck::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Weights
    |--------------------------------------------------------------------------
    | Points each check is worth. A pass earns the full weight, a warning half,
    | a failure nothing. The score is earned / total * 100, so it stays out of
    | 100 even if you change weights. The defaults add up to exactly 100.
    */
    'weights' => [
        'app_debug' => 10,
        'app_key' => 10,
        'app_env' => 6,
        'https' => 8,
        'session_cookie' => 6,
        'database' => 10,
        'migrations' => 8,
        'cache_driver' => 5,
        'queue_driver' => 5,
        'queue_heartbeat' => 5,
        'writable_paths' => 6,
        'env_exposure' => 6,
        'mail_transport' => 4,
        'scheduler' => 5,
        'disk_space' => 6,
    ],

    /*
    |--------------------------------------------------------------------------
    | Check settings
    |--------------------------------------------------------------------------
    */
    'writable_paths' => [
        'storage/app',
        'storage/framework/cache',
        'storage/framework/sessions',
        'storage/framework/views',
        'storage/logs',
        'bootstrap/cache',
    ],

    'disk' => [
        'path' => null,             // defaults to base_path()
        'warn_below_percent' => 20,
        'fail_below_percent' => 10,
    ],

    'probes' => [
        // When true, prod:check requests {APP_URL}/.env over HTTP and fails if it is served.
        'env_over_http' => false,
    ],

    'heartbeat' => [
        'enabled' => true,                  // registers the scheduler and queue heartbeats
        'path' => null,                     // defaults to storage/framework/readiness
        'scheduler_max_age_seconds' => 300, // scheduler runs every minute
        'queue_max_age_seconds' => 900,     // queue ping is dispatched every 5 minutes
    ],

    /*
    |--------------------------------------------------------------------------
    | Stored result
    |--------------------------------------------------------------------------
    | prod:check saves its last report here so a page or monitor can read it.
    */
    'store' => [
        'path' => null, // defaults to storage/app/readiness/last-check.json
    ],

    /*
    |--------------------------------------------------------------------------
    | Health endpoint
    |--------------------------------------------------------------------------
    */
    'health' => [
        'enabled' => true,
        'path' => 'health',
        'middleware' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Backup
    |--------------------------------------------------------------------------
    */
    'backup' => [
        'path' => null,                 // defaults to storage/backups
        'disks' => ['local', 'public'], // filesystem disks that are zipped
        'retention' => 7,               // newest archives kept
        'connection' => null,           // database connection, null = default
        'mysqldump' => 'mysqldump',
        'pg_dump' => 'pg_dump',
        'timeout' => 300,
    ],
];
