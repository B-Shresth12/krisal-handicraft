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

- Put the app behind Cloudflare (or any proxy that sets `CF-IPCountry`) so `/bootstrap` and `/currency` can suggest NPR to visitors in Nepal; without that header `detectedCountry` is `null`.
- Configure trusted proxies so rate limits key on the real client IP.
- The `/api/v1/health` endpoint is safe for uptime checks (no database details).
