# WedMoments — Environment & Stack Documentation (Phase 1)

## Verified Stack Versions
- **PHP:** 8.5.10 (`pdo_pgsql`, `pgsql`, `pdo_sqlite`, `gd`, `exif`, `zip`, `bcmath`, `pcntl`, `intl`, `sodium`)
- **Composer:** 2.10.3
- **Laravel Framework:** v13.48.0 (`laravel/laravel` v13.11.0)
- **Inertia.js:** `inertiajs/inertia-laravel` v3.8.0 & `@inertiajs/vue3` v3.12.0
- **Vue:** v3.5.48 (Composition API)
- **Tailwind CSS:** v4.0 (`@tailwindcss/vite`) + Vite v8.0
- **Redis Client:** `predis/predis` v3.8.2 (compatible with PHP 8.5 without `phpredis` C extension)
- **PHPUnit:** v12.5.50

## Local Services (PostgreSQL, Redis, MinIO S3)
Start backing services via Docker Compose:

```sh
docker compose up -d
```

For quick automated tests without external services, `phpunit.xml` uses SQLite `:memory:` and `array` cache/session drivers while preserving PostgreSQL-compatible schema definitions.

## Common Commands
- Run migrations & seeders: `php artisan migrate --seed`
- Build frontend assets: `npm run build`
- Run test suite: `php artisan test`
