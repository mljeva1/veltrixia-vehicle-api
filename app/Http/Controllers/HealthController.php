<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class HealthController extends Controller
{
    /**
     * GET /api/v1/health
     *
     * Returns the operational status of all critical system components.
     * Public endpoint — no authentication required.
     *
     * Response body:
     *   {
     *     "status": "ok" | "degraded",
     *     "checks": {
     *       "db":          "ok" | "error: <message>",
     *       "cache":       "ok" | "error: <message>",
     *       "vehicles_db": "ok" | "error: <message>"
     *     }
     *   }
     *
     * HTTP status: 200 when all checks pass, 503 when any check fails.
     */
    public function __invoke(): JsonResponse
    {
        $checks = [
            'db'          => $this->checkMainDb(),
            'cache'       => $this->checkCache(),
            'vehicles_db' => $this->checkVehiclesDb(),
        ];

        $allOk  = collect($checks)->every(fn ($v) => $v === 'ok');
        $status = $allOk ? 'ok' : 'degraded';

        return response()->json(compact('status', 'checks'), $allOk ? 200 : 503);
    }

    // ──────────────────────────────────────────────────────────────────────

    private function checkMainDb(): string
    {
        try {
            DB::select('SELECT 1');
            return 'ok';
        } catch (\Throwable $e) {
            return 'error: ' . $e->getMessage();
        }
    }

    private function checkCache(): string
    {
        try {
            $key = '_health_probe_' . getmypid();
            Cache::put($key, 'ok', 5);
            $val = Cache::get($key);
            Cache::forget($key);

            return $val === 'ok' ? 'ok' : 'error: read-back mismatch';
        } catch (\Throwable $e) {
            return 'error: ' . $e->getMessage();
        }
    }

    private function checkVehiclesDb(): string
    {
        // Resolve path dynamically so it tracks the VEHICLES_DB_DATABASE env var.
        $configured = (string) config('database.connections.vehicles_sqlite.database', '');
        $path = str_starts_with($configured, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:/', $configured)
            ? $configured
            : base_path($configured);

        if (! file_exists($path)) {
            return 'error: file not found';
        }

        if (! is_readable($path)) {
            return 'error: file not readable';
        }

        try {
            // Quick query via the dedicated vehicles connection
            DB::connection('vehicles_sqlite')->select('SELECT 1');
            return 'ok';
        } catch (\Throwable $e) {
            return 'error: ' . $e->getMessage();
        }
    }
}
