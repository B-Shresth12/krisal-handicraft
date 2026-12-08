# Deployment (storefront API)

What the API needs in production on top of the standard Laravel setup. Admin-specific tuning lives in `docs/production-optimization.md`.

## Environment

| Variable | Purpose | Default |
|---|---|---|
| `APP_URL` | Base for absolute image URLs (`/storage/...`) | – |
| `FRONTEND_URLS` | Comma-separated CORS origins for the React app | `http://localhost:5173,http://localhost:3000` |
| `FRONTEND_URL` | Single storefront base URL used in emailed links (password reset) | `http://localhost:5173` |
| `SANCTUM_EXPIRATION` | Customer token lifetime in minutes | `43200` (30 days) |
| `REVIEWS_REQUIRE_PURCHASE` | Only buyers may review a product | `false` |
| `MAIL_*` | Real SMTP/provider settings; verification codes and reset links are emailed | `log` mailer |
| `QUEUE_CONNECTION` | Verification emails are queued | `database` |

Keep all secrets only in `.env` on the server (never in git, never in `.env.example`). Rotating `APP_KEY` invalidates outstanding email verification codes and newsletter unsubscribe tokens.

## One-time steps

```bash
php artisan migrate --force        # additive migrations only
php artisan storage:link           # product/collection images
php artisan config:cache && php artisan route:cache
```

## Processes

- **Queue worker** (sends the verification-code emails): `php artisan queue:work --tries=3`, supervised (systemd/Supervisor).
- **Scheduler** (runs `carts:prune` daily to delete guest carts idle for more than 30 days): cron entry
  `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`

## Edge and network

- Visitor country (NPR for Nepal, USD otherwise): Cloudflare's `CF-IPCountry` is used when present; otherwise the server looks the client IP up at `GEOIP_URL` (default `https://api.country.is/{ip}`, cached per IP for a day, failures for 10 minutes, `GEOIP_TIMEOUT` seconds). The server needs outbound HTTPS for this; a failed lookup suggests USD. Behind a load balancer or reverse proxy that is not PHP-FPM's direct client, configure trusted proxies or every visitor looks like the proxy's IP (and gets USD).
- Configure trusted proxies so rate limits key on the real client IP.
- The `/api/v1/health` endpoint is safe for uptime checks (no database details).
