# Veltrixia Production Deployment Checklist

This checklist must be completed **before** any paying user is onboarded to a hosted
environment. Items marked **CRITICAL** will cause silent data loss, broken payments, or
security exposure if skipped.

---

## 1. Application Environment

| Variable | Required value | Risk if wrong |
|---|---|---|
| `APP_ENV` | `production` | Debug toolbars, verbose errors exposed |
| `APP_DEBUG` | `false` | **CRITICAL** — stack traces and `.env` values leak to HTTP responses |
| `APP_KEY` | 32-byte random (run `php artisan key:generate`) | Session/cookie decryption fails if rotated without re-encrypting sessions |
| `APP_URL` | `https://your-domain.com` | Email links, asset URLs, CORS headers break |
| `APP_FRONTEND_URL` | `https://your-domain.com` | Password reset links point to wrong host |

---

## 2. Database

### Application DB (users, subscriptions, API keys, logs)
| Variable | Required value |
|---|---|
| `DB_CONNECTION` | `mysql` or `pgsql` |
| `DB_HOST` | Production database host |
| `DB_PORT` | `3306` (MySQL) or `5432` (Postgres) |
| `DB_DATABASE` | Production database name |
| `DB_USERNAME` | Least-privilege application user |
| `DB_PASSWORD` | Strong random password — never the dev password |

> **CRITICAL**: SQLite (`DB_CONNECTION=sqlite`) is the current dev setting. It will
> corrupt under concurrent writes and is not suitable for production. Migrate to
> MySQL 8+ or PostgreSQL 14+ before first paid user.

### After switching database engine
```bash
php artisan migrate --force
php artisan db:seed --class=PlanSeeder --force
php artisan db:seed --class=ManufacturerMakeAliasSeeder --force
```

### Vehicle catalog DB
| Variable | Required value |
|---|---|
| `VEHICLES_DB_DATABASE` | Absolute path to `main_new_v2.sqlite` on the server |

> The catalog is read-only SQLite — this is fine for production. Ensure the file is
> on a fast local disk (not a network mount). Enable WAL mode (done automatically by
> `AppServiceProvider`).

---

## 3. Cache

| Variable | Required value |
|---|---|
| `CACHE_STORE` | `redis` |
| `REDIS_HOST` | Production Redis host |
| `REDIS_PORT` | `6379` |
| `REDIS_PASSWORD` | Strong random password |
| `REDIS_MAX_RETRIES` | `0` (already set — prevents long retry loops on Redis unavailability) |

> **CRITICAL**: Current `CACHE_STORE=file` is single-server only. VIN decode cache
> and rate-limit counters will not be shared across multiple app instances on
> `file` store. Switch to Redis before adding a second server.

---

## 4. Queue Worker

| Variable | Required value |
|---|---|
| `QUEUE_CONNECTION` | `redis` |

> **CRITICAL**: Current `QUEUE_CONNECTION=database` is safe for a single server but
> will not scale. All background jobs (payment webhook processing, usage notifications,
> failed-payment emails) go through this queue. On Redis switch:

```bash
# Start queue worker (use Supervisor in production)
php artisan queue:work redis --sleep=3 --tries=3 --backoff=60 --max-time=3600
```

### Supervisor config (minimum viable)
```ini
[program:veltrixia-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/veltrixia/artisan queue:work redis --sleep=3 --tries=3 --backoff=60
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/veltrixia/storage/logs/worker.log
stopwaitsecs=3600
```

### Monitor failed jobs
```bash
php artisan queue:failed        # list
php artisan queue:retry all     # retry all
php artisan queue:flush         # discard all failed (destructive)
```

> Set up a cron or Horizon dashboard to alert when `failed_jobs` count > 0.
> Stripe webhook retries (`RetryStripeWebhook` job) will land here on failure.

---

## 5. Stripe (Billing)

| Variable | Required value |
|---|---|
| `STRIPE_KEY` | Live publishable key (`pk_live_…`) |
| `STRIPE_SECRET` | **CRITICAL** — Live secret key (`sk_live_…`) |
| `STRIPE_WEBHOOK_SECRET` | Webhook signing secret from Stripe dashboard (`whsec_…`) |
| `STRIPE_PRICE_FREE` | Live Stripe Price ID for Free plan |
| `STRIPE_PRICE_BASIC` | Live Stripe Price ID for Basic plan |
| `STRIPE_PRICE_PRO` | Live Stripe Price ID for Pro plan |
| `STRIPE_PRICE_BIZ` | Live Stripe Price ID for Premium plan |

### Stripe webhook setup
1. In Stripe Dashboard → Developers → Webhooks: add endpoint `https://your-domain.com/stripe/webhook`
2. Select events: `customer.subscription.created`, `customer.subscription.updated`,
   `customer.subscription.deleted`, `invoice.payment_succeeded`, `invoice.payment_failed`
3. Copy the signing secret into `STRIPE_WEBHOOK_SECRET`

> **CRITICAL**: Using test keys (`sk_test_…`) in production silently accepts test
> card payments but creates no real charges. Verify keys start with `sk_live_`.

---

## 6. Mail / Transactional Email

| Variable | Required value |
|---|---|
| `MAIL_MAILER` | `smtp` (or `ses`, `mailgun`, `postmark`) |
| `MAIL_HOST` | Production SMTP host |
| `MAIL_PORT` | `587` (TLS) or `465` (SSL) |
| `MAIL_USERNAME` | SMTP account username |
| `MAIL_PASSWORD` | SMTP account password |
| `MAIL_ENCRYPTION` | `tls` |
| `MAIL_FROM_ADDRESS` | `noreply@your-domain.com` |
| `MAIL_FROM_NAME` | `Veltrixia` |

> Current config points to Mailtrap sandbox — emails are silently swallowed and
> never delivered to real users. Switch before onboarding any paying customer.

### SPF / DKIM / DMARC (DNS records)
These must be configured at your DNS provider before sending transactional email to
avoid spam classification. Records depend on your email provider:

| Record | Purpose | Example |
|---|---|---|
| SPF | Authorises your SMTP server to send from your domain | `v=spf1 include:sendgrid.net ~all` |
| DKIM | Cryptographic signature proving message origin | Add the TXT record from your email provider |
| DMARC | Policy for SPF/DKIM failures | `v=DMARC1; p=quarantine; rua=mailto:dmarc@your-domain.com` |

Verify with: https://mxtoolbox.com/dmarc.aspx

---

## 7. HTTPS / TLS

- All traffic must be served over HTTPS. Redirect HTTP → HTTPS at the web server layer.
- Use Let's Encrypt (Certbot) or a managed certificate from your host.
- Set `HTTPS_ONLY=true` (or set `SESSION_SECURE_COOKIE=true` in `config/session.php`).
- Verify the `X-Forwarded-For` header is trusted from your load balancer only.

In `config/session.php` / `.env`:
```
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
```

---

## 8. Logging

| Variable | Required value |
|---|---|
| `LOG_CHANNEL` | `stack` (default) — writes to `storage/logs/laravel.log` |
| `LOG_LEVEL` | `error` in production (not `debug`) |

- Rotate logs: configure `logrotate` or use `LOG_CHANNEL=daily`.
- For centralised logging: set `LOG_CHANNEL=papertrail` or use a Fluentd/Datadog sidecar.
- `api_request_logs` table in the app DB records endpoint, latency, status per request.
  Logs are kept 90 days per Privacy Policy — add a scheduled cleanup:

```bash
# In Kernel.php schedule:
$schedule->command('api-logs:prune --days=90')->daily();
```

---

## 9. Backups

### Application database (MySQL/Postgres)
- Daily automated backups with at least 7-day retention.
- Test restore procedure quarterly.
- Recommended: managed database service (RDS, PlanetScale, Supabase) with automatic backups.

### Vehicle catalog SQLite
- The `main_new_v2.sqlite` file is read-only reference data. Back it up alongside your
  application code — it should be in version control or a release artifact.

### `storage/` directory
- `storage/logs/` — include in backup or centralise via logging.
- `storage/framework/cache/` — ephemeral, no backup needed.
- `storage/app/` — include if you write any files there.

---

## 10. Server Hardening

- Run the app as a non-root user with minimal filesystem permissions.
- Set `expose_php = Off` in `php.ini` (removes `X-Powered-By: PHP/x.x.x` header).
- Block direct access to `.env`, `artisan`, `composer.json` at the web server layer.
- Restrict database access to app-server IPs only (no public DB port).
- Enable automatic security updates for the OS and PHP runtime.

---

## 11. Pre-Launch Verification Commands

Run these in sequence after deployment to a fresh production server:

```bash
# Confirm environment
php artisan env                         # must show "production"
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Run migrations
php artisan migrate --force

# Seed plans (idempotent)
php artisan db:seed --class=PlanSeeder --force

# Verify routes
php artisan route:list --path=api

# Run full test suite
php artisan test

# Start queue worker (if not managed by Supervisor)
php artisan queue:work redis --tries=3

# Send test email
php artisan mail:test --to=you@example.com   # if this command exists, else test via Tinker
```

---

## 12. Post-Launch Monitoring

| What to monitor | How |
|---|---|
| Failed jobs | `SELECT COUNT(*) FROM failed_jobs` or Horizon dashboard |
| HTTP 5xx errors | Web server error log + alert |
| Queue worker alive | Supervisor + health endpoint |
| Disk space (SQLite WAL) | `df -h` — WAL file grows under heavy write load |
| Stripe webhook delivery | Stripe Dashboard → Developers → Webhooks → Recent deliveries |
| API key abuse | `api_request_logs` table — high request counts from single key |
| Usage quota emails | Verify `UsageWarning` notification fires at 80% of plan limit |

---

## Quick Status: Local Dev vs Production

| Setting | Local (current) | Production (required) |
|---|---|---|
| `APP_ENV` | `local` | **`production`** |
| `APP_DEBUG` | `true` | **`false`** |
| `DB_CONNECTION` | `sqlite` | **`mysql` / `pgsql`** |
| `CACHE_STORE` | `file` | **`redis`** |
| `QUEUE_CONNECTION` | `database` | **`redis`** |
| `MAIL_MAILER` | Mailtrap sandbox | **Production SMTP** |
| `STRIPE_SECRET` | Test key | **Live key** |
| Queue worker | None (manual) | **Supervisor / systemd** |
| HTTPS | No | **Required** |
| SPF/DKIM/DMARC | Not applicable | **Required** |
