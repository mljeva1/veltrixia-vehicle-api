<?php

use App\Http\Controllers\ApiKeyController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PlansController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicVinCheckController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\UsageController;
use App\Http\Controllers\VehicleController;
use App\Http\Controllers\VehicleDiscoveryController;
use App\Http\Controllers\VinController;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

// Backwards-compatible alias: /api/brands → /api/v1/brands
Route::get('/brands', fn () => redirect('/api/v1/brands', 301));

// ── Public demo VIN check (no API key, IP-rate-limited) ─────────────────────
// Separate from the paid /v1/vin/decode endpoint — returns a trimmed public-safe
// response. Rate limit: 5 req/hr + 10 req/day per IP (dual-window).
Route::post('/public/vin-check', PublicVinCheckController::class)
    ->middleware('throttle:public-vin-check');

Route::prefix('v1')->group(function () {

    // ── Health check (public) ────────────────────────────────────────────────
    Route::get('/health', HealthController::class);

    // ── Stripe webhooks ─────────────────────────────────────────────────────
    Route::post('/stripe/webhook', [StripeWebhookController::class, 'handle']);

    // ── Plan catalogue (public) ──────────────────────────────────────────────
    Route::get('/plans', [PlansController::class, 'index']);

    // ── DEBUG: Login inspection ──────────────────────────────────────────────
    if (app()->isLocal()) {
        require __DIR__.'/debug.php';
    }

    // ── Vehicle discovery (public, cached) ───────────────────────────────────
    Route::get('/vehicles/years',  [VehicleDiscoveryController::class, 'years']);
    Route::get('/vehicles/models', [VehicleDiscoveryController::class, 'models']);
    Route::get('/vehicles/stats',  [VehicleDiscoveryController::class, 'stats']);

    // ── Vehicle collection ────────────────────────────────────────────────────
    // Registered BEFORE API Platform so this plain route takes priority for
    // the collection. Paginated + filterable; see VehicleController@index.
    Route::get('/vehicles', [VehicleController::class, 'index'])
        ->middleware(['apikey', 'plan.limits:auto']);

    // ── Vehicle detail ────────────────────────────────────────────────────────
    Route::get('/vehicles/{id}', [VehicleController::class, 'show'])
        ->whereNumber('id')
        ->middleware(['apikey', 'plan.limits:auto']);

    // ── Dashboard API (session-authed via Sanctum SPA) ───────────────────────
    // StartSession is required here so Sanctum can read the web session cookie
    // that was established by the web auth routes (POST /login etc. in web.php).
    Route::middleware([EnsureFrontendRequestsAreStateful::class, 'auth:sanctum'])->group(function () {
            // Current user — includes subscription summary
            Route::get('/user', function (Request $request) {
                /** @var \App\Models\User $user */
                $user = $request->user();

                $sub = Subscription::query()
                    ->with('plan')
                    ->where('user_id', $user->id)
                    ->whereIn('sub_status', [
                        SubscriptionStatus::Active->value,
                        SubscriptionStatus::Trialing->value,
                        SubscriptionStatus::PastDue->value,
                    ])
                    ->where(function ($q) {
                        $q->whereNull('current_period_end')
                            ->orWhere('current_period_end', '>=', now());
                    })
                    ->orderByDesc('current_period_end')
                    ->first();

                $subPayload = $sub ? [
                    'plan'                     => $sub->plan?->name,
                    'plan_code'                => $sub->plan?->code,
                    'status'                   => $sub->sub_status instanceof SubscriptionStatus
                        ? $sub->sub_status->value
                        : (string) $sub->sub_status,
                    'cancel_at_period_end'     => (bool) $sub->cancel_at_period_end,
                    'current_period_start'     => $sub->current_period_start?->toDateTimeString(),
                    'current_period_end'       => $sub->current_period_end?->toDateTimeString(),
                ] : null;

                return response()->json(array_merge($user->toArray(), ['subscription' => $subPayload]));
            });

            // Profile update — does not require verified email
            Route::patch('/user/profile', [ProfileController::class, 'update'])
                ->middleware('throttle:20,1');

            // ── Rute koje zahtijevaju verificiran email ──────────────────────
            Route::middleware(['verified'])->group(function () {
                // Upravljanje API ključevima
                Route::get('/keys',                 [ApiKeyController::class, 'index']);
                Route::post('/keys',                [ApiKeyController::class, 'store']);
                Route::patch('/keys/{apiKey}',      [ApiKeyController::class, 'rename'])->whereNumber('apiKey');
                Route::delete('/keys/{apiKey}',     [ApiKeyController::class, 'revoke'])->whereNumber('apiKey');

                // Naplata (Stripe Checkout + Billing Portal)
                Route::post('/checkout/session', [BillingController::class, 'createCheckoutSession'])
                    ->middleware('throttle:10,1');
                Route::post('/checkout/verify', [BillingController::class, 'verifyCheckoutSession'])
                    ->middleware('throttle:20,1');
                Route::post('/billing/portal', [BillingController::class, 'billingPortal'])
                    ->middleware('throttle:10,1');
                Route::post('/billing/sync', [BillingController::class, 'syncFromStripe'])
                    ->middleware('throttle:5,1');

                // Free plan activation (no payment required)
                Route::post('/subscription/activate-free', [BillingController::class, 'activateFreePlan'])
                    ->middleware('throttle:10,1');

                // Subscription lifecycle management
                Route::get('/user/subscription',    [SubscriptionController::class, 'show']);
                Route::post('/subscription/cancel', [SubscriptionController::class, 'cancel'])
                    ->middleware('throttle:10,1');
                Route::post('/subscription/resume', [SubscriptionController::class, 'resume'])
                    ->middleware('throttle:10,1');

                // RESTful /subscriptions/* namespace (mirrors above)
                Route::prefix('subscriptions')->group(function () {
                    Route::post('/',                [BillingController::class, 'createCheckoutSession'])
                        ->middleware('throttle:10,1');
                    Route::post('/verify',          [BillingController::class, 'verifyCheckoutSession'])
                        ->middleware('throttle:20,1');
                    Route::get('/current',          [SubscriptionController::class, 'show']);
                    Route::post('/current/upgrade', [BillingController::class, 'upgradePlan'])
                        ->middleware('throttle:10,1');
                    Route::delete('/current',       [SubscriptionController::class, 'cancel'])
                        ->middleware('throttle:10,1');
                    Route::post('/current/resume',  [SubscriptionController::class, 'resume'])
                        ->middleware('throttle:10,1');
                    Route::get('/invoices',         [InvoiceController::class, 'index']);
                });

                // Plan upgrade (legacy path kept for backward compatibility)
                Route::post('/checkout/upgrade', [BillingController::class, 'upgradePlan'])
                    ->middleware('throttle:10,1');

                // Potrošnja
                Route::get('/usage',         [UsageController::class, 'show']);
                Route::get('/usage/history', [UsageController::class, 'history']);
                Route::get('/me/analytics',  [UsageController::class, 'analytics']);

                // Invoice history
                Route::get('/invoices', [InvoiceController::class, 'index']);

                // GDPR — account deletion
                Route::delete('/user', [ProfileController::class, 'destroy'])
                    ->middleware('throttle:5,1');
            });
        });

    // ── Brands (public, cached) ───────────────────────────────────────────────
    Route::get('/brands', [BrandController::class, 'index']);

    // ── VIN Decode API ───────────────────────────────────────────────────────
    // Both routes use the 'vin' metric so VIN quota is tracked separately
    // from the main vehicle API quota.
    Route::prefix('vin')->middleware(['apikey', 'plan.limits:vin'])->group(function () {
        Route::post('/decode',       [VinController::class, 'decode']);
        Route::post('/decode/batch', [VinController::class, 'decodeBatch']);
    });

});
