# Production optimization

Settings that make the storefront API fast in production. Measurements and the reasoning behind the code-level changes are in `docs/performance.md`; deployment steps are in `docs/deployment.md`.

## Application

```bash
composer install --no-dev --optimize-autoloader
php artisan optimize          # config, events, routes and views cached
php artisan migrate --force   # additive migrations only
php artisan storage:link
```

- `APP_ENV=production`, `APP_DEBUG=false`. Debug mode adds noticeable overhead per request; the benchmark report is generated with it on locally.
- In production, `Model::shouldBeStrict()` (lazy-loading and attribute checks) is off automatically.
- In production, `DB::prohibitDestructiveCommands()` is on: `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback` and `db:wipe` refuse to run.
- OPcache on, with `opcache.validate_timestamps=0` (reload PHP-FPM on deploy) and `opcache.memory_consumption` of at least 128 MB. Optionally enable the JIT.
- Rerun `php artisan optimize` on every deploy. A stale config cache ignores `.env` changes.

## Cache store

The catalog cache (`App\Support\CatalogCache`) and the rate limiters live in the default cache store.

| Store | Warm catalog hit | Use when |
|---|---|---|
| `redis` | no SQL | recommended; also atomic `increment` for the version key and locks for `Cache::flexible` |
| `file` | no SQL | single server without Redis |
| `database` (current default) | about 12 small cache-table queries per request (rate limiter, version key, entry) | small sites only |

Switching store needs no code change: `CACHE_STORE=redis` plus `REDIS_*`. The version key is created lazily, so a new or cleared store simply starts cold.

## HTTP caching and CDN

- Public catalog responses carry an `ETag` and `Cache-Control: public, max-age=60, stale-while-revalidate=300`; a matching `If-None-Match` gets an empty `304`. A CDN (e.g. Cloudflare with "Respect existing headers") can serve them for up to a minute.
- `/bootstrap` and `/shipping/methods` send `Vary: CF-IPCountry`. The CDN must include that header in its cache key, or serve those two paths uncached.
- Everything else (cart, wishlist, account, orders, all writes) is `Cache-Control: no-store, private` with `Vary: Authorization, X-Guest-Token`. Never configure the CDN to cache those paths.
- CORS preflights are cached by browsers for a day (`max_age` 86400 in `config/cors.php`).

## Database (MySQL 8)

- Run `php artisan migrate --force` so the composite indexes from `2026_12_03_000001` exist; the natural product order uses `FORCE INDEX (products_active_sort_idx)` and fails if that index is missing.
- `innodb_buffer_pool_size`: about 60-70% of RAM on a dedicated database server, otherwise enough to hold the catalog tables (a few hundred MB).
- Enable the server slow log (`slow_query_log=1`, `long_query_time=0.5`) as well as the application log below.
- After large imports run `ANALYZE TABLE` on the catalog tables so the optimizer has fresh statistics.
- `DB_CONNECT_TIMEOUT` (default 5 s) makes workers fail fast when the database is down.
- `DB_PERSISTENT=true` reuses connections across PHP-FPM requests and saves the connect handshake. Enable it only if `max_connections` covers all FPM workers.

## Slow-query logging

`DB_SLOW_QUERY_MS` (default 500; 0 disables) logs every query at or above the threshold as a `Slow query` warning with its SQL and time. Bindings are never logged, so no personal data reaches the log. Pair it with a log channel that is actually monitored (`LOG_CHANNEL`, `LOG_LEVEL=warning`).

## Queue and scheduler

- Run a queue worker (`php artisan queue:work --max-time=3600`) under a supervisor. Mail (verification codes, password resets) is queued.
- Run the scheduler every minute (`* * * * * php artisan schedule:run`) for `carts:prune`.

## Catalog size

- `GET /products` without `limit` or `page`/`perPage` returns up to `SHOP_MAX_PRODUCTS_PER_REQUEST` (default 1000) rows. The storefront should page with `page`/`perPage` (meta block in the response) once the catalog grows past a few hundred products.
- Search uses `LIKE '%term%'` (no FULLTEXT; see `docs/decisions.md`). Revisit past ~10,000 products.

## Measuring

Never benchmark against real data. Use a separate `_perf` database:

```bash
# once
mysql -e "create database krusal_handicraft_perf character set utf8mb4 collate utf8mb4_unicode_ci"
DB_DATABASE=krusal_handicraft_perf php artisan migrate

DB_DATABASE=krusal_handicraft_perf php artisan perf:seed-catalog   # 5000 products, 25k reviews, 2k orders
DB_DATABASE=krusal_handicraft_perf php artisan perf:explain         # flags full scans / large filesorts
DB_DATABASE=krusal_handicraft_perf php artisan perf:benchmark       # writes docs/performance-report.md
DB_DATABASE=krusal_handicraft_perf php artisan perf:purge
```

All four commands refuse to run unless `APP_ENV=local` and the database name ends in `_perf`.
