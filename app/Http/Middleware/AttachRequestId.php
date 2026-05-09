<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Attaches a unique X-Request-Id header to every API response.
 *
 * If the caller already sends an X-Request-Id header, that value is reused
 * (useful for end-to-end tracing). Otherwise a random UUID is generated.
 * The ID is bound to the Laravel log context so all log entries for the
 * request are tagged automatically.
 */
class AttachRequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        // Honour a caller-provided ID (tracing), otherwise generate one
        $requestId = $request->header('X-Request-Id') ?: (string) Str::uuid();

        // Make the ID available in all log messages for this request
        Log::withContext(['request_id' => $requestId]);

        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('X-Request-Id', $requestId);

        return $response;
    }
}
