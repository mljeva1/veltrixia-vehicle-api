# Veltrixia Vehicle API

REST API for querying 90 K+ vehicle records. Built with Laravel 12, API Platform, Stripe billing, and SQLite.

---

## Stack

| Layer | Technology |
|---|---|
| Framework | Laravel 12 |
| API layer | API Platform 4 (JSON-LD / JSON) |
| Auth | Laravel Sanctum (session cookie) + custom API-key header |
| Billing | Stripe Checkout + Billing Portal (no SDK -- raw HTTP) |
| Databases | SQLite for app data, separate `vehicles.sqlite` read-only |
| Queue | Laravel queues (database driver in dev, Redis recommended in prod) |
| Tests | PHPUnit -- `php artisan test` |

---

## Local setup

```bash
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Set these in `.env`:

```
STRIPE_SECRET=sk_test_...
STRIPE_WEBHOOK_SECRET=whsec_...   # from Stripe Dashboard -> Webhooks
APP_URL=http://localhost:8000
FRONTEND_URL=http://localhost:8000
```

Stripe webhook forwarding (local dev):

```bash
stripe listen --forward-to localhost:8000/api/v1/stripe/webhook
```

---

## API routes (all under `/api/v1/`)

| Method | Path | Auth | Description |
|---|---|---|---|
| POST | `/register` | -- | Create account |
| POST | `/login` | -- | Session login |
| POST | `/logout` | session | Sign out |
| GET | `/user` | session | Current user |
| PATCH | `/user/profile` | session | Update name / email / password |
| GET | `/keys` | session | List API keys |
| POST | `/keys` | session | Create API key |
| DELETE | `/keys/{id}` | session | Revoke API key |
| POST | `/checkout/session` | session | Start Stripe Checkout |
| POST | `/checkout/verify` | session | Verify checkout session (post-redirect) |
| POST | `/checkout/upgrade` | session | Upgrade/downgrade existing subscription |
| POST | `/billing/portal` | session | Open Stripe Billing Portal |
| POST | `/billing/sync` | session | Re-sync subscription from Stripe |
| GET | `/usage` | session | Usage for current billing period |
| GET | `/brands` | -- **(public)** | List vehicle brands with counts (cached 1 h) |
| GET | `/vehicles` | API key | Query vehicles (paginated) |
| GET | `/vehicles/{id}` | API key | Single vehicle detail |
| POST | `/stripe/webhook` | Stripe-Signature | Stripe webhook receiver |

---

## Stripe webhook events handled

| Event | Action |
|---|---|
| `checkout.session.completed` | Creates/activates subscription immediately after payment |
| `customer.subscription.created` | Syncs new subscription + period dates |
| `customer.subscription.updated` | Syncs plan change, period renewal, cancel flag |
| `customer.subscription.deleted` | Marks subscription as `canceled` |
| `invoice.payment_failed` | Marks subscription as `past_due` |
| `invoice.payment_succeeded` | Restores `past_due` -> `active` |

Idempotency enforced via `stripe_webhook_events.provider_event_id` (unique index).
Failed events are retried once after 10 minutes via the queue (`RetryStripeWebhook` job).

**Signature verification**: the full `STRIPE_WEBHOOK_SECRET` value (including the `whsec_` prefix)
is used as the HMAC key — exactly as Stripe's own PHP/Node/Go SDKs do. Do **not** strip the prefix.

---

## Vehicle database schema (vehicles.sqlite)

The read-only `database/vehicles.sqlite` file now includes several tables beyond the
original `VEHICLES` table.  **No migrations are required** — all structure already exists
in the file.

| Table | Purpose |
|---|---|
| `VEHICLES` | Core data — 1 row per engine variant. `year_from` / `year_to` are pre-parsed INTEGERs. `car_data_json` stores full specs. |
| `vehicle_index` | 1:1 search index by `vehicle_id`. Contains numeric columns (`engine_cc`, `power_hp`, `doors`, etc.) and normalised text (`make_norm`, `model_norm`, `fuel_type`, `drivetrain`, `gearbox_type`). |
| `vin_lookup_cache` | Cache for offline VIN decode results. TTL = 30 days. |
| `vin_pattern_stats` | Aggregated VIN patterns from real-world VINs: `(wmi, vds, year) → model distribution`. Enables soft scoring during VIN matching. |
| `vpic_wmi` | WMI codes → make / manufacturer / country / vehicle type (offline copy of NHTSA vPIC). |
| `vpic_make` | Make ID → name lookup. |
| `vpic_manufacturer` | Manufacturer ID → name lookup. |
| `vpic_country` | Country ID → name lookup. |
| `vpic_vehicle_type` | Vehicle type ID → name lookup. |

---

## VIN decode endpoint

```
GET /api/v1/vehicles?vin={VIN}
Authorization: Bearer {api_key}   (or X-API-Key header)
```

Runs a fully **offline** VIN decode using the local `vehicles.sqlite` database.
No external APIs are called; quota is consumed from the standard vehicle metric.

### Optional hint params (improve matching accuracy)

| Param | Type | Example |
|---|---|---|
| `fuel_type` | string | `petrol` |
| `engine_cc` | integer | `1984` |
| `power_hp`  | integer | `150` |
| `doors`     | integer | `4` |
| `drivetrain` | string | `fwd` |
| `gearbox_type` | string | `auto` |

### Example response

```json
{
  "vin": "WAUZZZ8K9DA123456",
  "status": "partial",
  "cached": false,
  "core": {
    "format_valid": true,
    "wmi": {
      "code": "WAU",
      "make": "Audi",
      "manufacturer": "AUDI AG",
      "country": "GERMANY",
      "vehicle_type": "Passenger Car"
    },
    "vds": { "raw": "ZZ8K9D" },
    "vis": {
      "raw": "A123456",
      "year_code": "D",
      "year_candidates": [1983, 2013],
      "year": 2013,
      "year_confidence": 0.5,
      "plant_code": "A",
      "serial": "123456"
    }
  },
  "match": {
    "best_vehicle_id": 42,
    "confidence": 0.73,
    "alternatives": [
      { "vehicle_id": 42, "score": 73 },
      { "vehicle_id": 87, "score": 50 }
    ]
  },
  "signals": {
    "pattern_hint": { "used": false, "top_models": [] },
    "matched_by": ["fuel_type"],
    "mismatch": [],
    "unknown": []
  }
}
```

### Status values

| Status | Meaning |
|---|---|
| `ok` | Confidence ≥ 0.60 and at least one match |
| `partial` | WMI found but confidence < 0.60, or few candidates |
| `unmatched` | WMI not in database or no candidates found |
| `error` | VIN failed format validation (422 is returned instead) |

### How `pattern_hint` affects scoring

`vin_pattern_stats` stores real-world VIN → model distribution data:

```
(wmi, vds, year) → { model: "a4", cnt: 214, total_cnt: 257 }
```

For each candidate, if the VDS+WMI+year matches a stats row with `total_cnt ≥ 30`
(statistically significant sample), a **soft bonus** is applied to the candidate's score:

| Pattern probability `p` | Bonus |
|---|---|
| p ≥ 0.70 | +25 points |
| p ≥ 0.50 | +12 points |
| p ≥ 0.30 | +5 points |
| p < 0.30 or `total_cnt < 30` | 0 (no bonus) |

This never penalises mismatches — it only promotes candidates that match historically
observed patterns.  `signals.pattern_hint.used` is `true` when the bonus was applied.

### Full scoring formula per candidate

```
score = 50   (base — make match already guaranteed)
      + 20   (year in production range)
      ± 5/-3 (each hint: +5 match / −3 mismatch / 0 unknown)
      + 0..25 (pattern_hint bonus — see above)

confidence = clamp(score / 100, 0.10, 0.99)
```

---

## New vehicle list filters (backed by vehicle_index)

The following query parameters are now available on `GET /api/v1/vehicles` in addition
to the existing `brand`, `model`, `year`, `fuel_type`, `body_type`, `q` filters:

| Param | Example | Notes |
|---|---|---|
| `make` | `Audi` | Alias for `brand` |
| `engine_cc` | `1984` | Exact CC match from vehicle_index |
| `power_hp` | `150` | Exact HP match from vehicle_index |
| `doors` | `4` | Number of doors |
| `drivetrain` | `fwd` | fwd / rwd / awd / 4wd (case-insensitive) |
| `gearbox_type` | `auto` | auto / manual / cvt / dct (case-insensitive) |

Response items now include the normalised index fields:
`make_norm`, `model_norm`, `platform_code`, `engine_cc`, `power_hp`, `power_kw`,
`doors`, `drivetrain`, `gearbox_type`, `gearbox_speeds`.

---



```bash
php artisan test
```

Expected: all tests green.

Key coverage:
- Auth (register, login, logout, password reset)
- API key CRUD + middleware (401 missing key / 402 no subscription / 429 over limit)
- Plan limits -- single key and **multi-key combined period limit**
- `X-RateLimit-*` response headers
- Stripe webhook (all handled event types + idempotency + `checkout.session.completed`)
- Vehicle API filters, search, sorting, pagination

---

## Production checklist

### Required before go-live

- [ ] **Queue worker** -- run `php artisan queue:work --tries=3 --backoff=60` under
  Supervisor or systemd. Webhook retries and usage-warning emails depend on it.
- [ ] **Stripe webhook secret** -- copy `whsec_...` from Stripe Dashboard -> Webhooks
  -> your endpoint and set `STRIPE_WEBHOOK_SECRET` in production `.env`.
- [ ] **APP_KEY** -- generate with `php artisan key:generate`; never reuse the dev key.
- [ ] **Database backups** -- daily `sqlite3 database/database.sqlite ".backup backup.sqlite"`,
  7-day retention minimum. Store off-server (S3, Backblaze, etc.).
- [ ] **HTTPS** -- terminate TLS at the reverse proxy. Set `SESSION_SECURE_COOKIE=true`
  and add `FORCE_HTTPS=true` in `.env`.
- [ ] **Rate limiting at gateway** -- add Nginx `limit_req` zone or Cloudflare rate-limit
  rules as a first line of defence before Laravel throttle middleware.
- [ ] **Log rotation** -- configure `logrotate` for `storage/logs/*.log`
  (daily, 14-day retention).
- [ ] **Centralised logs & alerts** -- ship logs to Papertrail/Logtail/Datadog.
  Alert on: HTTP 5xx rate > 1%, webhook `failed` events in `stripe_webhook_events` table.
- [ ] **`APP_DEBUG=false`** in production -- verify: `php artisan config:show app | grep debug`.
- [x] **Mail driver** -- configured via Mailtrap sandbox SMTP (`MAIL_MAILER=smtp`, `sandbox.smtp.mailtrap.io:2525`).

### Recommended

- [ ] **Redis** for cache and queue (`CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`) --
  improves rate-limit accuracy under concurrent requests.
- [ ] **Opcache** -- enable `opcache.enable=1` in `php.ini` for ~3x throughput improvement.
- [ ] **Uptime monitoring** -- add a check on `GET /api/v1/brands` (public, no auth)
  with Better Uptime or UptimeRobot.
- [ ] **Incident runbook** -- document steps for: webhook failures, billing sync issues,
  DB corruption recovery, hotfix deploy process.
- [ ] **Migrate off SQLite** (app DB) -- consider PostgreSQL or MySQL under concurrent write
  load. `vehicles.sqlite` can remain read-only.

---

## License

MIT

