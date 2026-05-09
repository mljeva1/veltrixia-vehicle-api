<?php

namespace App\Providers;

use App\OpenApi\OpenApiDecorator;
use ApiPlatform\OpenApi\Factory\OpenApiFactory;
use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Decorate the API Platform OpenAPI factory to inject plain Laravel routes
        // (e.g. GET /api/brands) into the Swagger documentation.
        // We extend the concrete class so the decorator also applies when the CLI
        // `api:openapi:export` command resolves OpenApiFactory directly.
        $this->app->extend(OpenApiFactory::class, function (OpenApiFactoryInterface $factory) {
            return new OpenApiDecorator($factory);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Public demo VIN check — strict two-window cap.
        // perHour(5): burst protection for evaluation use, resets each hour.
        // perDay(10): caps daily throughput to block sustained scraping.
        // Monthly theoretical max: 10 × 30 = 300 (vs free plan's 50 — intentionally
        // above the free tier to remain useful but well below Basic at 1,000/month).
        RateLimiter::for('public-vin-check', function (Request $request) {
            $response = function () {
                return response()->json([
                    'message' => 'Too many requests. The public demo allows 5 VIN checks per hour and 10 per day.',
                    'error'   => 'rate_limit_exceeded',
                    'hint'    => 'Create a free account for 50 VIN decodes per month with no restrictions.',
                ], 429);
            };

            return [
                Limit::perHour(5)->by($request->ip())->response($response),
                Limit::perDay(10)->by($request->ip())->response($response),
            ];
        });

        ResetPassword::createUrlUsing(function (object $notifiable, string $token) {
            return config('app.frontend_url')."/reset-password/$token?email={$notifiable->getEmailForPasswordReset()}";
        });

        // Enable WAL mode for SQLite — allows concurrent reads + one writer without "database is locked" errors
        if (config('database.default') === 'sqlite' || config('database.connections.sqlite.driver') === 'sqlite') {
            DB::connection('sqlite')->getPdo()->exec('PRAGMA journal_mode=WAL;');
        }
        // Also for the vehicles_sqlite connection if it exists
        if (config('database.connections.vehicles_sqlite')) {
            try {
                $pdo = DB::connection('vehicles_sqlite')->getPdo();
                $pdo->exec('PRAGMA journal_mode=WAL;');

                // Create indexes for common filter columns — "IF NOT EXISTS" makes this idempotent
                $pdo->exec('CREATE INDEX IF NOT EXISTS idx_vehicles_car_name   ON VEHICLES (car_name);');
                $pdo->exec('CREATE INDEX IF NOT EXISTS idx_vehicles_car_model  ON VEHICLES (car_model);');
                $pdo->exec('CREATE INDEX IF NOT EXISTS idx_vehicles_name_model ON VEHICLES (car_name, car_model);');
            } catch (\Throwable) {}
        }
    }
}
