<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Records per-request metrics into api_request_logs after the response is sent.
 *
 * Uses terminate() so logging never adds latency to the user's response.
 * DB failures are caught silently — observability must never break the API.
 *
 * Skips: OPTIONS (CORS preflight), /up (health), /api/docs (Swagger UI).
 */
class LogApiRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        // Record start time in nanoseconds (hrtime is monotonic, immune to NTP drift)
        $request->attributes->set('_log_start_ns', hrtime(true));
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        // Skip preflight and non-API noise
        if (
            $request->method() === 'OPTIONS'
            || $request->is('up')
            || $request->is('api/docs*')
        ) {
            return;
        }

        $startNs = $request->attributes->get('_log_start_ns');
        if ($startNs === null) {
            return;
        }

        $ms = (int) round((hrtime(true) - $startNs) / 1_000_000);

        /** @var ApiKey|null $apiKey */
        $apiKey = $request->attributes->get('api_key');

        // Build a short, readable endpoint label: "GET api/v1/vehicles"
        $routeUri   = $request->route()?->uri() ?? ltrim($request->path(), '/');
        $endpoint   = substr($request->method() . ' ' . $routeUri, 0, 120);

        // X-Request-Id is set by AttachRequestId on the response header
        $requestId = $response->headers->get('X-Request-Id');

        try {
            DB::table('api_request_logs')->insert([
                'request_id'       => $requestId,
                'endpoint'         => $endpoint,
                'api_key_id'       => $apiKey?->id,
                'user_id'          => $apiKey?->user_id,
                'status_code'      => $response->getStatusCode(),
                'response_time_ms' => $ms,
                'created_at'       => now()->toDateTimeString(),
            ]);
        } catch (\Throwable) {
            // Non-critical: silently discard if DB is unavailable or table missing
        }
    }
}
