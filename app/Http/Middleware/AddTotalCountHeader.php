<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reads the x_total_count request attribute (set by VehicleProvider)
 * and injects it as an X-Total-Count response header.
 *
 * This allows API consumers to know the total number of matching records
 * for a collection query without fetching every page.
 */
class AddTotalCountHeader
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $total = $request->attributes->get('x_total_count');

        if ($total !== null) {
            if (method_exists($response, 'withHeaders')) {
                $response = $response->withHeaders(['X-Total-Count' => (string) $total]);
            } else {
                $response->headers->set('X-Total-Count', (string) $total);
            }
        }

        return $response;
    }
}
