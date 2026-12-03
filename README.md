# Production Readiness Kit

An installable Laravel package that tells you whether an app is ready for production, and gives it the three things most apps forget: a health endpoint, a verified backup command and a deploy gate for CI.

- `prod:check` runs 15 real checks, prints a pass/warn/fail table with a one-line fix for anything not passing, and scores the app out of 100. The exit code is non-zero on any failure, so it can gate a deploy. `--json` is for CI.
- `GET /health` is a shallow liveness probe. `GET /health?deep=1` also checks the database and cache and returns 503 when either is down.
- `prod:backup` dumps the database, zips your storage disks into a timestamped archive, verifies the archive by re-hashing every entry against a manifest, then prunes old backups by a retention count.
- The demo app in this repo installs the package and shows the last result on a read-only page.

Laravel 13, PHP 8.3. The demo runs on SQLite; the package is database-agnostic (SQLite, MySQL/MariaDB and PostgreSQL dumps are supported).

![Hardened run](docs/screenshots/02-report-hardened.png)

## Repository layout

```
packages/production-readiness-kit/   the package (namespace Elhasany\ReadinessKit)
app/ resources/ routes/ tests/       the demo app that installs it
scripts/demo.sh                      runs the kit twice (local, hardened) and writes docs/output/
docs/output, docs/screenshots        real output captured from the demo
```

## Install in any Laravel app

```bash
composer require elhasany/production-readiness-kit    # or add a path/vcs repository first
php artisan vendor:publish --tag=readiness-config     # optional: config/readiness.php
php artisan vendor:publish --tag=readiness-stubs      # optional: .env.production.example
```

The service provider is auto-discovered. Nothing needs publishing to work. In this repo the package is installed from `packages/` through a composer path repository.

For the scheduler and queue checks, keep the usual cron entry running (`* * * * * php artisan schedule:run`) and a queue worker under a supervisor.

## `prod:check`

```bash
php artisan prod:check            # table
php artisan prod:check --strict   # warnings also fail the run
php artisan prod:check --json     # machine readable, same exit codes
php artisan prod:check --no-store # do not save the result for the status page
```

Exit code: `0` when nothing failed (warnings are allowed), `1` when any check failed (or any warning with `--strict`). A check that throws is reported as a failure, never as a crash.

Real output from the demo, as shipped (local env) and hardened: [`docs/output/prod-check-local.txt`](docs/output/prod-check-local.txt), [`docs/output/prod-check-hardened.txt`](docs/output/prod-check-hardened.txt), [`docs/output/prod-check-hardened.json`](docs/output/prod-check-hardened.json).

### Checks and weights

A pass earns the full weight, a warning half, a failure nothing. `score = earned / total * 100`, rounded. The default weights add up to exactly 100 (a test enforces it) and can be changed in `config/readiness.php`; the score is normalised if you change them. Grades: A 90+, B 80+, C 70+, D 50+, F below.

| Check id | Weight | Fails when | Warns when |
|---|---:|---|---|
| `app_debug` | 10 | `APP_DEBUG` is on | |
| `app_key` | 10 | key empty, or wrong length for the cipher | |
| `app_env` | 6 | env is `local`, `testing`, `dev` or `development` | |
| `https` | 8 | `APP_URL` is not https | generated URLs are not https (no `URL::forceHttps()`) |
| `session_cookie` | 6 | `session.secure` is not true, or `http_only` is false | no SameSite, or `none` |
| `database` | 10 | `select 1` fails on the default connection | |
| `migrations` | 8 | migrations table missing, or any migration pending | |
| `cache_driver` | 5 | store uses the `array` or `null` driver | |
| `queue_driver` | 5 | connection uses `sync` or `null` | `deferred` or `background` |
| `queue_heartbeat` | 5 | last worker heartbeat older than 15 min | no heartbeat yet |
| `writable_paths` | 6 | a configured storage/cache directory is missing or not writable | |
| `env_exposure` | 6 | web root is the project root, or a `.env*` file is inside `public/`, or (optional HTTP probe) `/.env` is served | probe could not reach the site |
| `mail_transport` | 4 | mailer is `array` or `null` | mailer is `log`, or SMTP host is localhost |
| `scheduler` | 5 | last scheduled run older than 5 min | scheduler never ran |
| `disk_space` | 6 | under 10% free | under 20% free |

Notes on what is and is not detected:

- Checks look at the effective configuration and the filesystem of the machine that runs the command. Run `prod:check` on the server (or in the release container) to get a truthful result, not on a laptop.
- Scheduler and queue worker liveness are measured with heartbeats. The package registers two scheduled tasks: a closure every minute that writes a marker, and a queued job every five minutes that a worker must process. Disable them with `readiness.heartbeat.enabled`.
- "HTTPS forced" checks `APP_URL` and what `url('/')` generates. It cannot see a TLS redirect done by your web server or load balancer.
- The `.env` exposure check is filesystem based by default. Set `readiness.probes.env_over_http` to also request `{APP_URL}/.env`.

### Writing your own check

```php
use Elhasany\ReadinessKit\Checks\AbstractCheck;
use Elhasany\ReadinessKit\Support\CheckResult;

final class RedisReachableCheck extends AbstractCheck
{
    public const WEIGHT = 5;
    public function id(): string { return 'redis'; }
    public function name(): string { return 'Redis is reachable'; }
    public function run(): CheckResult
    {
        return Redis::ping()
            ? CheckResult::pass('Redis answered.')
            : CheckResult::fail('Redis did not answer.', 'Check REDIS_HOST and that the server is up.');
    }
}
```

Add the class to `readiness.checks` and its weight to `readiness.weights`.

## `/health`

```
GET /health            200 {"status":"ok","timestamp":"..."}
GET /health?deep=1     200 {"status":"ok","checks":{"database":{"ok":true,"latency_ms":0.5},"cache":{"ok":true,"latency_ms":6}}}
                       503 {"status":"unhealthy",...,"checks":{"database":{"ok":false,...}}}
```

The shallow form never touches a dependency, so it is safe for a load balancer liveness probe. The deep form runs `select 1` and a cache write/read round trip. Error details are not returned. The route has no session or cookie middleware. Change the path, add middleware (for example `throttle:60,1`) or turn it off in `readiness.health`. Captured responses: [`docs/output/health.txt`](docs/output/health.txt), [`docs/output/health-503.txt`](docs/output/health-503.txt).

## `prod:backup`

```bash
php artisan prod:backup                  # retention from config (default 7)
php artisan prod:backup --keep=14
php artisan prod:backup --no-storage     # database only
php artisan prod:backup --no-database    # storage disks only
```

1. Dumps the default (or `readiness.backup.connection`) database: SQLite through `VACUUM INTO` (a consistent copy), MySQL/MariaDB through `mysqldump --single-transaction`, PostgreSQL through `pg_dump`. The password is passed by environment variable, never on the command line.
2. Zips the local filesystem disks listed in `readiness.backup.disks` (default `local` and `public`), skipping the backup directory itself.
3. Writes `manifest.json` with the size and SHA-256 of every entry.
4. Writes to `*.partial`, re-opens the archive, checks the zip structure, and re-hashes every entry against the manifest. Only a verified archive is renamed to `backup-YYYYMMDD-HHMMSS-mmm.zip` in `storage/backups`.
5. Prunes archives beyond the retention count, oldest first. Only files matching the backup name pattern are ever deleted. A failed backup leaves no partial file and prunes nothing.

Limits, stated plainly: non-local disks (S3) are rejected rather than silently skipped; archives stay on the same machine unless you copy them off (schedule `prod:backup` and ship the file elsewhere); `mysqldump` or `pg_dump` must be installed for those drivers. Samples: [`docs/output/prod-backup-3-pruned.txt`](docs/output/prod-backup-3-pruned.txt).

## Demo app

```bash
composer install && cp .env.example .env && php artisan key:generate
npm install && npm run build
php artisan migrate --seed
php artisan serve                 # http://127.0.0.1:8000
php artisan prod:check            # then reload the page
bash scripts/demo.sh              # full local-vs-hardened walkthrough
```

`/` is a read-only page showing the last stored result and score. Access goes through the `view-readiness` gate (`DEMO_PUBLIC_REPORT=false` requires a signed-in user). The stylesheet is built with Vite; there is no CDN. Error pages (403, 404, 419, 429, 500, 503) are themed.

## Tests

```bash
php artisan test
```

Covers every check in both directions, score weights and grades (weights sum to 100, a fully failing environment scores 0, a fully configured one scores 100), exit codes with failures, warnings and `--strict`, the JSON shape, the health endpoint (200 and 503, no error leakage, input validation), backup creation, archive contents, verification failures (truncated, forged checksum, missing manifest), retention, failed backups, config publishing, command and route registration, heartbeats and the report page.

## Author

Abdallah Elhasany | عبدالله الحسني
