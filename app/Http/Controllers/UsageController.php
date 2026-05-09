<?php

namespace App\Http\Controllers;

use App\Enums\SubscriptionStatus;
use App\Models\ApiUsageRollup;
use App\Models\Subscription;
use App\Models\UsagePeriod;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UsageController extends Controller
{
    /**
     * Return the authenticated user's usage for the current billing period.
     *
     * GET /api/v1/usage
     */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        $subscription = Subscription::query()
            ->with('plan')
            ->where('user_id', $user->id)
            ->whereIn('sub_status', [
                SubscriptionStatus::Active->value,
                SubscriptionStatus::Trialing->value,
            ])
            ->where(function ($q) {
                $q->whereNull('current_period_end')
                    ->orWhere('current_period_end', '>=', now());
            })
            ->orderByDesc('current_period_end')
            ->first();

        if (! $subscription) {
            return response()->json(['message' => 'No active subscription.'], 402);
        }

        // Resolve the exact period_key for this subscription (mirrors EnforcePlanLimits logic)
        $periodType = (string) $subscription->plan->period_type;
        if ($periodType === 'calendar_month') {
            $periodKey = 'cal:' . now()->format('Y-m');
        } else {
            $pStart = $subscription->current_period_start
                ? Carbon::parse($subscription->current_period_start)
                : now()->startOfMonth();
            $pEnd = $subscription->current_period_end
                ? Carbon::parse($subscription->current_period_end)
                : now()->endOfMonth();
            $periodKey = 'bill:' . $pStart->toDateString() . '_' . $pEnd->toDateString();
        }

        $period = UsagePeriod::query()
            ->where('user_id', $user->id)
            ->where('period_key', $periodKey)
            ->first();

        $used = $period
            ? (int) ApiUsageRollup::query()
                ->where('usage_period_id', $period->id)
                ->sum('requests')
            : 0;

        $limit = (int) $subscription->plan->req_per_period;

        return response()->json([
            'plan'                 => $subscription->plan->name,
            'sub_status'           => $subscription->sub_status,
            'cancel_at_period_end' => (bool) $subscription->cancel_at_period_end,
            'period_start'         => $subscription->current_period_start,
            'period_end'           => $subscription->current_period_end,
            'requests_used'        => $used,
            'requests_limit'       => $limit > 0 ? $limit : 'unlimited',
            'requests_remaining'   => $limit > 0 ? max(0, $limit - $used) : 'unlimited',
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Return the authenticated user's full usage history across all billing periods.
     *
     * GET /api/v1/usage/history
     *
     * Each entry contains the period key, total requests, and period boundaries.
     * Results are ordered most-recent first and limited to 24 entries (2 years of monthly).
     */
    public function history(Request $request): JsonResponse
    {
        $user = $request->user();

        $periods = UsagePeriod::query()
            ->where('user_id', $user->id)
            ->orderByDesc('period_start')
            ->limit(24)
            ->get();

        $history = $periods->map(function (UsagePeriod $period) {
            $totalRequests = (int) ApiUsageRollup::query()
                ->where('usage_period_id', $period->id)
                ->sum('requests');

            return [
                'period_key'   => $period->period_key,
                'period_start' => $period->period_start,
                'period_end'   => $period->period_end,
                'requests'     => $totalRequests,
            ];
        })->values()->all();

        return response()->json([
            'history' => $history,
            'total'   => count($history),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Return detailed analytics on raw request logs for the authenticated user.
     *
     * GET /api/v1/me/analytics
     *
     * Aggregates requests across all the user's API keys for the past 30 days.
     * Shows top endpoints, daily breakdown, and response time metrics.
     *
     * Useful for understanding actual API usage patterns and performance.
     */
    public function analytics(Request $request): JsonResponse
    {
        $user = $request->user();

        $analytics = new \App\Services\ApiAnalyticsService();

        // Aggregate across all of the user's API keys
        $apiKeyIds = $user->apiKeys()
            ->pluck('id')
            ->toArray();

        if (empty($apiKeyIds)) {
            return response()->json([
                'message' => 'No API keys found.',
                'data' => [
                    'total_requests' => 0,
                    'keys' => [],
                ],
            ]);
        }

        $thirtyDaysAgo = now()->subDays(30)->startOfDay();

        // Summary per key + overall aggregates
        $keyData = [];
        $totalRequests = 0;
        $totalAvgResponseTime = 0;

        foreach ($apiKeyIds as $keyId) {
            $summary = $analytics->getUsageSummary($keyId);
            $keyData[] = [
                'api_key_id' => $keyId,
                'total_requests' => $summary['total_requests'],
                'avg_response_time_ms' => $summary['avg_response_time_ms'],
            ];
            $totalRequests += $summary['total_requests'];
        }

        // Average response time across all keys
        if (! empty($keyData)) {
            $totalAvgResponseTime = (float) \Illuminate\Support\Facades\DB::table('api_request_logs')
                ->whereIn('api_key_id', $apiKeyIds)
                ->where('created_at', '>=', $thirtyDaysAgo)
                ->avg('response_time_ms');
        }

        // Top endpoints aggregated across all keys
        $topEndpoints = \Illuminate\Support\Facades\DB::table('api_request_logs')
            ->select(
                'endpoint',
                \Illuminate\Support\Facades\DB::raw('COUNT(*) as request_count'),
                \Illuminate\Support\Facades\DB::raw('AVG(response_time_ms) as avg_response_time_ms')
            )
            ->whereIn('api_key_id', $apiKeyIds)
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

        // Daily totals across all keys
        $dailyTotals = \Illuminate\Support\Facades\DB::table('api_request_logs')
            ->select(
                \Illuminate\Support\Facades\DB::raw("DATE(created_at) as date"),
                \Illuminate\Support\Facades\DB::raw('COUNT(*) as request_count'),
                \Illuminate\Support\Facades\DB::raw('AVG(response_time_ms) as avg_response_time_ms')
            )
            ->whereIn('api_key_id', $apiKeyIds)
            ->where('created_at', '>=', $thirtyDaysAgo)
            ->groupBy(\Illuminate\Support\Facades\DB::raw('DATE(created_at)'))
            ->orderBy('date')
            ->get()
            ->map(fn ($row) => [
                'date' => $row->date,
                'request_count' => (int) $row->request_count,
                'avg_response_time_ms' => round($row->avg_response_time_ms, 2),
            ])
            ->values()
            ->all();

        return response()->json([
            'period' => 'last_30_days',
            'total_requests' => $totalRequests,
            'avg_response_time_ms' => round($totalAvgResponseTime, 2),
            'keys' => $keyData,
            'top_endpoints' => $topEndpoints,
            'daily_totals' => $dailyTotals,
        ]);
    }
}
