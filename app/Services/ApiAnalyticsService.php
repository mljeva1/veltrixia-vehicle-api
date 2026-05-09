<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Simple analytics queries on api_request_logs for SaaS metrics.
 *
 * Provides raw usage data without pre-aggregation — queries run ad-hoc
 * for now; can be optimized later with materialized views if needed.
 */
class ApiAnalyticsService
{
    /**
     * Get usage summary for a specific API key.
     *
     * Returns requests count, top endpoints, average response time,
     * and daily breakdown for the past 30 days.
     */
    public function getUsageSummary(int $apiKeyId): array
    {
        $thirtyDaysAgo = now()->subDays(30)->startOfDay();

        // Total requests in last 30 days
        $totalRequests = (int) DB::table('api_request_logs')
            ->where('api_key_id', $apiKeyId)
            ->where('created_at', '>=', $thirtyDaysAgo)
            ->count();

        // Average response time
        $avgResponseTime = (float) DB::table('api_request_logs')
            ->where('api_key_id', $apiKeyId)
            ->where('created_at', '>=', $thirtyDaysAgo)
            ->avg('response_time_ms');

        // Top endpoints by request count
        $topEndpoints = DB::table('api_request_logs')
            ->select(
                'endpoint',
                DB::raw('COUNT(*) as request_count'),
                DB::raw('AVG(response_time_ms) as avg_response_time_ms')
            )
            ->where('api_key_id', $apiKeyId)
            ->where('created_at', '>=', $thirtyDaysAgo)
            ->groupBy('endpoint')
            ->orderByDesc('request_count')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'endpoint' => $row->endpoint,
                'request_count' => (int) $row->request_count,
                'avg_response_time_ms' => round($row->avg_response_time_ms, 2),
            ])
            ->values()
            ->all();

        // Daily breakdown for the past 30 days
        $dailyBreakdown = DB::table('api_request_logs')
            ->select(
                DB::raw("DATE(created_at) as date"),
                DB::raw('COUNT(*) as request_count'),
                DB::raw('AVG(response_time_ms) as avg_response_time_ms')
            )
            ->where('api_key_id', $apiKeyId)
            ->where('created_at', '>=', $thirtyDaysAgo)
            ->groupBy(DB::raw('DATE(created_at)'))
            ->orderBy('date')
            ->get()
            ->map(fn ($row) => [
                'date' => $row->date,
                'request_count' => (int) $row->request_count,
                'avg_response_time_ms' => round($row->avg_response_time_ms, 2),
            ])
            ->values()
            ->all();

        return [
            'api_key_id' => $apiKeyId,
            'period' => 'last_30_days',
            'total_requests' => $totalRequests,
            'avg_response_time_ms' => round($avgResponseTime, 2),
            'top_endpoints' => $topEndpoints,
            'daily_breakdown' => $dailyBreakdown,
        ];
    }

    /**
     * Get requests per endpoint for a date range.
     *
     * Useful for understanding API usage patterns across all clients.
     */
    public function getRequestsByEndpoint(
        ?\DateTimeInterface $startDate = null,
        ?\DateTimeInterface $endDate = null
    ): array {
        $startDate = $startDate ?? now()->subDays(7)->startOfDay();
        $endDate = $endDate ?? now()->endOfDay();

        return DB::table('api_request_logs')
            ->select(
                'endpoint',
                DB::raw('COUNT(*) as request_count'),
                DB::raw('AVG(response_time_ms) as avg_response_time_ms'),
                DB::raw('MIN(response_time_ms) as min_response_time_ms'),
                DB::raw('MAX(response_time_ms) as max_response_time_ms')
            )
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('endpoint')
            ->orderByDesc('request_count')
            ->get()
            ->map(fn ($row) => [
                'endpoint' => $row->endpoint,
                'request_count' => (int) $row->request_count,
                'avg_response_time_ms' => round($row->avg_response_time_ms, 2),
                'min_response_time_ms' => (int) $row->min_response_time_ms,
                'max_response_time_ms' => (int) $row->max_response_time_ms,
            ])
            ->values()
            ->all();
    }

    /**
     * Get requests per API key per day for a date range.
     *
     * Useful for understanding which keys are most active.
     */
    public function getRequestsByApiKeyPerDay(
        ?\DateTimeInterface $startDate = null,
        ?\DateTimeInterface $endDate = null
    ): array {
        $startDate = $startDate ?? now()->subDays(7)->startOfDay();
        $endDate = $endDate ?? now()->endOfDay();

        return DB::table('api_request_logs')
            ->select(
                'api_key_id',
                DB::raw("DATE(created_at) as date"),
                DB::raw('COUNT(*) as request_count'),
                DB::raw('AVG(response_time_ms) as avg_response_time_ms')
            )
            ->where('api_key_id', '!=', null) // Exclude unauth requests
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('api_key_id', DB::raw('DATE(created_at)'))
            ->orderByDesc('date')
            ->orderBy('api_key_id')
            ->get()
            ->map(fn ($row) => [
                'api_key_id' => (int) $row->api_key_id,
                'date' => $row->date,
                'request_count' => (int) $row->request_count,
                'avg_response_time_ms' => round($row->avg_response_time_ms, 2),
            ])
            ->values()
            ->all();
    }

    /**
     * Get requests per user per day (aggregated from all their API keys).
     */
    public function getRequestsByUserPerDay(
        ?\DateTimeInterface $startDate = null,
        ?\DateTimeInterface $endDate = null
    ): array {
        $startDate = $startDate ?? now()->subDays(7)->startOfDay();
        $endDate = $endDate ?? now()->endOfDay();

        return DB::table('api_request_logs')
            ->select(
                'user_id',
                DB::raw("DATE(created_at) as date"),
                DB::raw('COUNT(*) as request_count'),
                DB::raw('AVG(response_time_ms) as avg_response_time_ms')
            )
            ->where('user_id', '!=', null) // Exclude unauth requests
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('user_id', DB::raw('DATE(created_at)'))
            ->orderByDesc('date')
            ->orderBy('user_id')
            ->get()
            ->map(fn ($row) => [
                'user_id' => (int) $row->user_id,
                'date' => $row->date,
                'request_count' => (int) $row->request_count,
                'avg_response_time_ms' => round($row->avg_response_time_ms, 2),
            ])
            ->values()
            ->all();
    }
}
