<?php

namespace App\Http\Middleware;

use App\Enums\SubscriptionStatus;
use App\Models\ApiKey;
use App\Models\ApiUsageRollup;
use App\Models\Subscription;
use App\Models\UsagePeriod;
use App\Notifications\UsageWarning;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnforcePlanLimits
{
    public function handle(Request $request, Closure $next, string $metric = 'vehicle'): Response
    {
        // 'auto' resolves to 'vin' when a ?vin= param is present, otherwise 'vehicle'.
        // This lets a single route like GET /vehicles serve both purposes with correct quota.
        if ($metric === 'auto') {
            $metric = $request->query('vin') !== null ? 'vin' : 'vehicle';
        }

        $apiKey = $request->attributes->get('api_key');

        if (! $apiKey instanceof ApiKey) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $subscription = Subscription::query()
            ->with('plan')
            ->where('user_id', $apiKey->user_id)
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

        if (! $subscription || ! $subscription->plan) {
            return $this->paymentRequired('No active subscription.');
        }

        $plan = $subscription->plan;

        // Share the resolved plan with downstream controllers so they don't
        // need to reload the same subscription+plan within the same request.
        $request->attributes->set('plan', $plan);

        if (! $plan->is_active) {
            return $this->paymentRequired('Plan is inactive.');
        }

        // ── Pick the correct quota columns based on metric ─────────────────
        $isVin = ($metric === 'vin');

        $minuteLimit = $isVin
            ? (int) ($plan->vin_req_per_min ?: $plan->req_per_min)   // fall back to main limit if 0
            : (int) $plan->req_per_min;

        $periodLimit = $isVin
            ? (int) $plan->vin_per_period
            : (int) $plan->req_per_period;

        if ($minuteLimit > 0) {
            $minuteNow = now();
            $minuteBucket = $minuteNow->format('YmdHi');
            $minuteCacheKey = "rate:min:apikey:{$apiKey->id}:{$metric}:{$minuteBucket}";

            // Cache::add = atomic «set if not exists», ispravlja race condition
            Cache::add($minuteCacheKey, 0, $minuteNow->copy()->addSeconds(70));

            $minuteCount = (int) Cache::increment($minuteCacheKey);

            if ($minuteCount > $minuteLimit) {
                return response()->json([
                    'message'    => 'Per-minute rate limit exceeded.',
                    'error'      => 'rate_limit_exceeded',
                    'limit_type' => 'minute',
                    'limit'      => $minuteLimit,
                ], 429);
            }
        }

        [$periodStart, $periodEnd, $periodKey] = $this->resolvePeriodWindow(
            $subscription,
            (string) $plan->period_type
        );

        $usagePeriod = UsagePeriod::query()->firstOrCreate(
            [
                'user_id' => $apiKey->user_id,
                'period_key' => $periodKey,
            ],
            [
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'period_status' => 'open',
            ]
        );

        $periodUsed = (int) ApiUsageRollup::query()
            ->where('usage_period_id', $usagePeriod->id)
            ->where('metric', $metric)
            ->sum('requests');

        if ($periodLimit > 0 && $periodUsed >= $periodLimit) {
            return response()->json([
                'message' => 'Period limit exceeded.',
                'limit_type' => 'period',
                'limit' => $periodLimit,
            ], 429)->withHeaders([
                'X-RateLimit-Limit'     => $periodLimit,
                'X-RateLimit-Remaining' => 0,
                'X-RateLimit-Reset'     => $periodEnd->timestamp,
            ]);
        }

        // Transakcija + lockForUpdate sprečava race condition:
        // Zaključavamo SVE rollup redove za period da bismo atomarno provjerili ukupno korištenje.
        $txResult = DB::transaction(function () use ($apiKey, $usagePeriod, $periodLimit, $metric) {
            // Zaključaj sve rollup redove za ovaj period i metric (svi API ključevi korisnika)
            $allRollups = ApiUsageRollup::query()
                ->where('usage_period_id', $usagePeriod->id)
                ->where('metric', $metric)
                ->lockForUpdate()
                ->get();

            $totalUsed = (int) $allRollups->sum('requests');

            // Provjeri ukupni limit unutar transakcije (atomarno)
            if ($periodLimit > 0 && $totalUsed >= $periodLimit) {
                return ['allowed' => false, 'total' => $totalUsed]; // limit pređen
            }

            // Nađi ili kreiraj rollup red za ovaj konkretni API ključ + metric
            $rollup = $allRollups->first(fn ($r) => (int) $r->api_key_id === (int) $apiKey->id);

            if (! $rollup) {
                $rollup = ApiUsageRollup::create([
                    'api_key_id'      => $apiKey->id,
                    'usage_period_id' => $usagePeriod->id,
                    'metric'          => $metric,
                    'requests'        => 0,
                    'last_request_at' => now(),
                ]);
            }

            ApiUsageRollup::where('id', $rollup->id)->update([
                'requests'        => DB::raw('requests + 1'),
                'last_request_at' => now(),
            ]);

            return ['allowed' => true, 'total' => $totalUsed + 1];
        });

        if (! $txResult['allowed']) {
            return response()->json([
                'message'    => 'Period limit exceeded.',
                'error'      => 'plan_limit_exceeded',
                'limit_type' => 'period',
                'limit'      => $periodLimit,
            ], 429)->withHeaders([
                'X-RateLimit-Limit'     => $periodLimit,
                'X-RateLimit-Remaining' => 0,
                'X-RateLimit-Reset'     => $periodEnd->timestamp,
            ]);
        }

        $totalAfterIncrement = $txResult['total'];

        ApiKey::where('id', $apiKey->id)->update([
            'last_used_at' => now(),
        ]);

        // ── Usage warning notification at 80% ─────────────────────────────
        if ($periodLimit > 0) {
            $warningKey = "usage_warning_sent:{$apiKey->user_id}:{$usagePeriod->id}";
            if ($totalAfterIncrement >= (int) ceil($periodLimit * 0.8) && ! Cache::has($warningKey)) {
                // Mark as sent BEFORE notifying to prevent race-condition double-emails
                Cache::put($warningKey, true, $periodEnd);
                $user = $apiKey->user;
                $user?->notify(new UsageWarning(
                    planName:  $plan->name,
                    used:      $totalAfterIncrement,
                    limit:     $periodLimit,
                    periodEnd: $periodEnd->toFormattedDateString(),
                ));
            }
        }

        $response = $next($request);

        // Dodaj rate limit headere (rade i na Laravel i na Symfony response tipovima)
        // VIN routes get X-RateLimit-VIN-* headers; vehicle routes keep the standard names.
        $remaining = $periodLimit > 0 ? max(0, $periodLimit - $totalAfterIncrement) : PHP_INT_MAX;

        if ($isVin) {
            $rateHeaders = [
                'X-RateLimit-VIN-Limit'     => $periodLimit > 0 ? $periodLimit : 'unlimited',
                'X-RateLimit-VIN-Remaining' => $periodLimit > 0 ? $remaining   : 'unlimited',
                'X-RateLimit-VIN-Reset'     => $periodEnd->timestamp,
                'X-RateLimit-VIN-Window'    => 'period',
            ];
        } else {
            $rateHeaders = [
                'X-RateLimit-Limit'     => $periodLimit > 0 ? $periodLimit : 'unlimited',
                'X-RateLimit-Remaining' => $periodLimit > 0 ? $remaining   : 'unlimited',
                'X-RateLimit-Reset'     => $periodEnd->timestamp,
                'X-RateLimit-Window'    => 'period',
            ];
        }

        if (method_exists($response, 'withHeaders')) {
            $response = $response->withHeaders($rateHeaders);
        } else {
            foreach ($rateHeaders as $headerName => $headerValue) {
                $response->headers->set($headerName, (string) $headerValue);
            }
        }

        return $response;
    }

    private function resolvePeriodWindow(Subscription $subscription, string $periodType): array
    {
        if ($periodType === 'calendar_month') {
            $start = now()->startOfMonth();
            $end = now()->endOfMonth();
            $key = 'cal:' . $start->format('Y-m');

            return [$start, $end, $key];
        }

        $start = $subscription->current_period_start
            ? Carbon::parse($subscription->current_period_start)
            : now()->startOfMonth();

        $end = $subscription->current_period_end
            ? Carbon::parse($subscription->current_period_end)
            : now()->endOfMonth();

        $key = 'bill:' . $start->toDateString() . '_' . $end->toDateString();

        return [$start, $end, $key];
    }

    private function paymentRequired(string $message): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'error'   => 'no_active_subscription',
        ], 402);
    }

    private function forbidden(string $message): JsonResponse
    {
        return response()->json(['message' => $message], 403);
    }
}
