<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiKey
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $this->extractToken($request);

        if (!$token) {
            return response()->json([
                'message' => 'Missing API key.',
                'error'   => 'missing_api_key',
            ], 401);
        }

        $hash = hash('sha256', $token);

        $apiKey = ApiKey::query()
            ->with('user')
            ->where('key_hash', $hash)
            ->whereNull('revoked_at')
            ->first();

        if (!$apiKey || !$apiKey->user || $apiKey->user->is_blocked) {
            return response()->json([
                'message' => 'Invalid API key.',
                'error'   => 'invalid_api_key',
            ], 401);
        }

        Auth::setUser($apiKey->user);
        $request->attributes->set('api_key', $apiKey);

        return $next($request);
    }

    private function extractToken(Request $request): ?string
    {
        $bearer = $request->bearerToken();
        if ($bearer) {
            return trim($bearer);
        }

        $header = $request->header('X-API-Key');
        if ($header) {
            return trim($header);
        }

        return null;
    }

    private function unauthorized(string $message): JsonResponse
    {
        return response()->json(['message' => $message], 401);
    }
}
