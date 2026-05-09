<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Polish API Responses — Add X-API-Version header to all JSON responses.
 */
class PolishApiResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Add API version header to all JSON responses
        $contentType = $response->headers->get('Content-Type', '');
        if (strpos($contentType, 'application/json') !== false) {
            $response->headers->set('X-API-Version', 'v1', true);
        }

        return $response;
    }
}
