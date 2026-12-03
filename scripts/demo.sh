#!/usr/bin/env bash
# Runs the kit against this demo app twice: as shipped (local env) and with a hardened production env.
# Output goes to docs/output/.
set -euo pipefail
cd "$(dirname "$0")/.."
mkdir -p docs/output

php artisan migrate:fresh --seed --force >/dev/null
php artisan prod:check --no-ansi > docs/output/prod-check-local.txt || true

hardened() {
  APP_ENV=production APP_DEBUG=false APP_URL=https://readiness.example.test \
  SESSION_SECURE_COOKIE=true SESSION_HTTP_ONLY=true SESSION_SAME_SITE=lax \
  MAIL_MAILER=smtp MAIL_HOST=smtp.mailgun.example "$@"
}

# A real scheduler tick and a real queue worker pass, so both heartbeats exist.
hardened php artisan schedule:run >/dev/null
hardened php artisan tinker --execute='Elhasany\ReadinessKit\Jobs\QueueHeartbeatJob::dispatch();' >/dev/null
hardened php artisan queue:work --once --stop-when-empty >/dev/null

hardened php artisan prod:check --no-ansi > docs/output/prod-check-hardened.txt || true
hardened php artisan prod:check --json --no-store > docs/output/prod-check-hardened.json || true

hardened php artisan prod:backup --keep=2 --no-ansi > docs/output/prod-backup-1.txt
sleep 0.01
hardened php artisan prod:backup --keep=2 --no-ansi > docs/output/prod-backup-2.txt
sleep 0.01
hardened php artisan prod:backup --keep=2 --no-ansi > docs/output/prod-backup-3-pruned.txt
ls -l storage/backups > docs/output/backups-listing.txt
