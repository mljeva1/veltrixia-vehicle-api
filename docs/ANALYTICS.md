# API Analytics

Basic usage analytics on top of `api_request_logs` for SaaS metrics and API monetization.

## Service: ApiAnalyticsService

Located at `app/Services/ApiAnalyticsService.php`

### Methods

#### `getUsageSummary(int $apiKeyId): array`

Returns comprehensive usage metrics for a specific API key over the last 30 days.

```php
$analytics = new \App\Services\ApiAnalyticsService();
$summary = $analytics->getUsageSummary(123); // API key ID
```

**Example Output:**
```json
{
  "api_key_id": 123,
  "period": "last_30_days",
  "total_requests": 2847,
  "avg_response_time_ms": 24.53,
  "top_endpoints": [
    {
      "endpoint": "GET api/v1/vehicles",
      "request_count": 1205,
      "avg_response_time_ms": 18.4
    },
    {
      "endpoint": "GET api/v1/vehicles/{id}",
      "request_count": 892,
      "avg_response_time_ms": 22.1
    },
    {
      "endpoint": "POST api/v1/vin/decode",
      "request_count": 750,
      "avg_response_time_ms": 35.2
    }
  ],
  "daily_breakdown": [
    {
      "date": "2026-02-20",
      "request_count": 72,
      "avg_response_time_ms": 21.3
    },
    {
      "date": "2026-02-21",
      "request_count": 118,
      "avg_response_time_ms": 25.1
    },
    {
      "date": "2026-03-20",
      "request_count": 95,
      "avg_response_time_ms": 26.8
    }
  ]
}
```

---

#### `getRequestsByEndpoint(startDate?, endDate?): array`

Get request counts and response time stats per endpoint (default: last 7 days).

```php
$analytics = new \App\Services\ApiAnalyticsService();
$byEndpoint = $analytics->getRequestsByEndpoint();
```

**Example Output:**
```json
[
  {
    "endpoint": "GET api/v1/vehicles",
    "request_count": 8492,
    "avg_response_time_ms": 19.2,
    "min_response_time_ms": 4,
    "max_response_time_ms": 156
  },
  {
    "endpoint": "GET api/v1/vehicles/{id}",
    "request_count": 6234,
    "avg_response_time_ms": 20.7,
    "min_response_time_ms": 3,
    "max_response_time_ms": 142
  },
  {
    "endpoint": "POST api/v1/vin/decode",
    "request_count": 3182,
    "avg_response_time_ms": 38.4,
    "min_response_time_ms": 12,
    "max_response_time_ms": 892
  }
]
```

---

#### `getRequestsByApiKeyPerDay(startDate?, endDate?): array`

Get daily request counts per API key (default: last 7 days). Useful for identifying active keys.

```php
$analytics = new \App\Services\ApiAnalyticsService();
$byKey = $analytics->getRequestsByApiKeyPerDay();
```

**Example Output:**
```json
[
  {
    "api_key_id": 123,
    "date": "2026-03-20",
    "request_count": 342,
    "avg_response_time_ms": 22.1
  },
  {
    "api_key_id": 124,
    "date": "2026-03-20",
    "request_count": 189,
    "avg_response_time_ms": 25.3
  },
  {
    "api_key_id": 123,
    "date": "2026-03-19",
    "request_count": 298,
    "avg_response_time_ms": 20.8
  }
]
```

---

#### `getRequestsByUserPerDay(startDate?, endDate?): array`

Get daily request counts per user, aggregated across all their API keys.

```php
$analytics = new \App\Services\ApiAnalyticsService();
$byUser = $analytics->getRequestsByUserPerDay();
```

---

## Endpoint: GET /api/v1/me/analytics

Returns detailed analytics for the authenticated user across all their API keys.

**Auth:** Requires `auth:sanctum` + verified email

**Example Request:**
```bash
curl -H "Authorization: Bearer $SESSION_TOKEN" \
  https://api.example.com/api/v1/me/analytics
```

**Example Response:**
```json
{
  "period": "last_30_days",
  "total_requests": 18247,
  "avg_response_time_ms": 23.8,
  "keys": [
    {
      "api_key_id": 123,
      "total_requests": 10482,
      "avg_response_time_ms": 22.1
    },
    {
      "api_key_id": 124,
      "total_requests": 7765,
      "avg_response_time_ms": 26.2
    }
  ],
  "top_endpoints": [
    {
      "endpoint": "GET api/v1/vehicles",
      "request_count": 9847,
      "avg_response_time_ms": 18.9
    },
    {
      "endpoint": "GET api/v1/vehicles/{id}",
      "request_count": 5213,
      "avg_response_time_ms": 21.3
    },
    {
      "endpoint": "POST api/v1/vin/decode",
      "request_count": 3187,
      "avg_response_time_ms": 38.1
    }
  ],
  "daily_totals": [
    {
      "date": "2026-02-20",
      "request_count": 487,
      "avg_response_time_ms": 22.4
    },
    {
      "date": "2026-03-20",
      "request_count": 624,
      "avg_response_time_ms": 24.1
    }
  ]
}
```

---

## No Aggregation Table

The current design uses **direct queries** on `api_request_logs` without pre-aggregation. This keeps things simple and avoids the complexity of:
- Background jobs to aggregate data
- Stale data issues
- Extra storage

**If query performance degrades** (at millions of logs), consider:
- Materialized views for high-frequency queries
- A separate `api_analytics_daily` table populated by a nightly job
- Time-series database like InfluxDB for long-term storage

For now, the logging middleware has indexes on `(api_key_id, created_at)`, `(user_id, created_at)`, and `(endpoint, created_at)` which support these queries well.
