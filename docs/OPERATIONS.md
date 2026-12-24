# WedMoments — Operational Runbook & Monitoring

## Health Endpoints
- Liveness: `GET /up`
- Readiness (PostgreSQL + Storage probe): `GET /health/ready` (returns HTTP `200` `{ "status": "ok" }` or `503` `{ "status": "degraded" }`)

## Scheduled Maintenance & Retention
- `php artisan wedmoments:cleanup-expired` runs hourly via `routes/console.php`:
  - Marks expired `guest_sessions` (`expires_at <= now()`) as `expired`.
  - Purges expired `album_exports` ZIP archives and deletes their `storage_objects`.

## Monitoring Checklist & Alert Thresholds
Monitor continuously in staging and production:
- **CPU / RAM / Swap:** Alert if RAM > 80% or swap active on 4 GB VPS.
- **Disk Usage:** Alert if VPS SSD > 75% (verify temp upload/ZIP files in `/tmp` and logs are rotated).
- **Bandwidth:** Track inbound/outbound VPS transfer against provider allowance (1,536 GB reference).
- **PostgreSQL:** Active connections, slow queries (> 200 ms), lock waits on `guest_sessions`.
- **Redis & Queue:** `php artisan queue:failed`, queue depth, job wait time, Redis memory usage.
- **Reverb:** Active WebSocket connections and supervisor restarts.
- **Object Storage:** S3 PUT/GET error rates and p95 latency.

## Backups & Recovery
- Schedule daily `pg_dump` backups encrypted off-VPS and test restore quarterly.
- Enable S3 bucket versioning/lifecycle rules on external object storage.
- Recover failed queue jobs with `php artisan queue:retry all` after resolving root cause.
