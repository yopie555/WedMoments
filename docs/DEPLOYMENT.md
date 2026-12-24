# WedMoments — Production Deployment Guide

## 1. Initial Target VPS Profile
Designed for initial single-VPS deployment on Ubuntu 24.04 (2 vCPU, 4 GB RAM, 60 GB SSD, ~1.5 TB monthly bandwidth allowance) with **external S3-compatible object storage** for all photo originals, framed outputs, thumbnails, and ZIP exports.

- **Important:** Do **not** store the event photo library on the VPS SSD. Keep `FILESYSTEM_DISK=s3` in production and serve public/signed assets from object storage / CDN.
- **Capacity Guidance:** Designed for 500–1,000 total attendees per event as an initial product target. Never assume 500–1,000 simultaneous active users without running staged tests (`load-tests/wedmoments-k6.js`) and measuring p50/p95/p99 latency, RAM, CPU, and DB connections.

## 2. Environment Variables (`.env`)
Copy `.env.example` and configure:
- `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://your-domain`
- `DB_CONNECTION=pgsql`, `DB_HOST=127.0.0.1`, `DB_DATABASE=wedmoments`
- `REDIS_CLIENT=predis` (or `phpredis` if installed), `SESSION_DRIVER=redis`, `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`
- `FILESYSTEM_DISK=s3`, `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_ENDPOINT`, `AWS_USE_PATH_STYLE_ENDPOINT`
- `BROADCAST_CONNECTION=reverb` (when running Reverb supervisor program)

## 3. Build & Release Steps (Build Assets in CI, Not on Production VPS)
```sh
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

## 4. Process Supervision & Cron
1. Install [deploy/supervisor-wedmoments.conf](file:///Users/n3ro555/Documents/project/htdocs/weddingbooth/deploy/supervisor-wedmoments.conf) to `/etc/supervisor/conf.d/wedmoments.conf`:
   ```sh
   sudo supervisorctl reread
   sudo supervisorctl update
   sudo supervisorctl status
   ```
2. Add Laravel Scheduler cron (`* * * * * cd /var/www/wedmoments && php artisan schedule:run >> /dev/null 2>&1`) so `wedmoments:cleanup-expired` runs hourly.

## 5. Staged Scale-Out Path
1. **Stage 1:** Single VPS (Laravel + PostgreSQL + Redis + 2 queue workers + Reverb) + External S3 object storage.
2. **Stage 2:** Separate PostgreSQL or image-processing/ZIP queue workers onto dedicated nodes when CPU/RAM/I/O telemetry shows contention.
3. **Stage 3:** Move Reverb WebSocket server to a dedicated instance or managed realtime service if concurrent socket count pressures RAM.
4. **Stage 4:** Add multiple stateless Laravel app nodes behind a load balancer sharing PostgreSQL, Redis, and S3.
