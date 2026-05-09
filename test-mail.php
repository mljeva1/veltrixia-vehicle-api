<?php

/**
 * test-mail.php — Testira UsageWarning email notifikaciju
 *
 * Pokretanje: php test-mail.php [--fire] [--simulate]
 *
 *   (bez argumenata)  — prikaže stanje usage-a za prvog korisnika
 *   --fire            — direktno pošalje UsageWarning email na Mailtrap (zaobilazi queue + threshold)
 *   --simulate        — simulira requestove do 80% limita u bazi, zatim šalje notifikaciju
 *   --reset           — briše cache ključ "usage_warning_sent" (za ponovni test)
 */

require __DIR__ . '/vendor/autoload.php';

$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Enums\SubscriptionStatus;
use App\Models\ApiKey;
use App\Models\ApiUsageRollup;
use App\Models\Subscription;
use App\Models\UsagePeriod;
use App\Notifications\UsageWarning;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

$args = array_slice($argv, 1);
$doFire     = in_array('--fire', $args);
$doSimulate = in_array('--simulate', $args);
$doReset    = in_array('--reset', $args);

// ── Pronađi prvog korisnika s aktivnom pretplatom i API ključem ─────────────
$subscription = Subscription::query()
    ->with(['plan', 'user'])
    ->whereIn('sub_status', [
        SubscriptionStatus::Active->value,
        SubscriptionStatus::Trialing->value,
    ])
    ->where(function ($q) {
        $q->whereNull('current_period_end')
            ->orWhere('current_period_end', '>=', now());
    })
    ->whereHas('user', fn ($q) => $q->whereHas('apiKeys', fn ($q2) => $q2->whereNull('revoked_at')))
    ->first();

if (! $subscription) {
    echo "❌  Nema korisnika s aktivnom pretplatom i validnim API ključem.\n";
    exit(1);
}

$user    = $subscription->user;
$plan    = $subscription->plan;
$apiKey  = ApiKey::where('user_id', $user->id)->whereNull('revoked_at')->first();

// Odredi period
$start = $subscription->current_period_start
    ? Carbon::parse($subscription->current_period_start)
    : now()->startOfMonth();
$end = $subscription->current_period_end
    ? Carbon::parse($subscription->current_period_end)
    : now()->endOfMonth();
$periodKey = ($plan->period_type === 'calendar_month')
    ? 'cal:' . now()->format('Y-m')
    : 'bill:' . $start->toDateString() . '_' . $end->toDateString();

$usagePeriod = UsagePeriod::firstOrCreate(
    ['user_id' => $user->id, 'period_key' => $periodKey],
    ['period_start' => $start, 'period_end' => $end, 'period_status' => 'open']
);

$periodUsed  = (int) ApiUsageRollup::where('usage_period_id', $usagePeriod->id)
    ->where('metric', 'vehicle')->sum('requests');
$periodLimit = (int) $plan->req_per_period;
$threshold   = (int) ceil($periodLimit * 0.8);
$warningKey  = "usage_warning_sent:{$user->id}:{$usagePeriod->id}";
$warningSent = Cache::has($warningKey);

// ── Prikaz stanja ────────────────────────────────────────────────────────────
echo "\n";
echo "══════════════════════════════════════════════════════\n";
echo "  UsageWarning test — VeltrixiaAPI\n";
echo "══════════════════════════════════════════════════════\n";
echo "  Korisnik    : {$user->name} <{$user->email}>\n";
echo "  Plan        : {$plan->name} (req_per_period={$periodLimit})\n";
echo "  Period      : {$start->toDateString()} → {$end->toDateString()}\n";
echo "  Korišteno   : {$periodUsed} / {$periodLimit}\n";
echo "  80% prag    : {$threshold} requestova\n";
echo "  Email poslan: " . ($warningSent ? '✅ Da (cache ključ postoji)' : '❌ Ne') . "\n";
echo "  API ključ   : " . ($apiKey ? $apiKey->prefix . '...' : 'nema') . "\n";
echo "══════════════════════════════════════════════════════\n\n";

if ($doReset) {
    Cache::forget($warningKey);
    echo "🔄  Cache ključ obrisan — email može biti poslan ponovo.\n\n";
    $warningSent = false;
}

// ── --simulate: dodaj requestove do 80% limita ──────────────────────────────
if ($doSimulate && $periodLimit > 0) {
    $needed = max(0, $threshold - $periodUsed);
    if ($needed === 0) {
        echo "ℹ️   Već si na/iznad 80% praga ({$periodUsed}/{$periodLimit}). Nema potrebe za simulacijom.\n\n";
    } else {
        echo "⚙️   Simuliram {$needed} requestova (do 80% praga = {$threshold})...\n";

        $rollup = ApiUsageRollup::firstOrCreate(
            ['api_key_id' => $apiKey->id, 'usage_period_id' => $usagePeriod->id, 'metric' => 'vehicle'],
            ['requests' => 0, 'last_request_at' => now()]
        );

        ApiUsageRollup::where('id', $rollup->id)->update([
            'requests'        => \Illuminate\Support\Facades\DB::raw("requests + {$needed}"),
            'last_request_at' => now(),
        ]);

        $periodUsed += $needed;
        echo "✅  Baza ažurirana: {$periodUsed}/{$periodLimit} requestova.\n\n";
    }
}

// ── --fire: direktno pošalji notifikaciju ────────────────────────────────────
if ($doFire || $doSimulate) {
    if ($warningSent && ! $doReset) {
        echo "⚠️   Email je već poslan u ovom periodu (cache ključ postoji).\n";
        echo "     Pokreni s --reset da obrišeš ključ i pošalješ ponovo.\n\n";
    } else {
        $queueConn = config('queue.default');
        echo "📧  Šaljem UsageWarning email...\n";
        echo "    QUEUE_CONNECTION={$queueConn}\n";

        if ($queueConn !== 'sync') {
            echo "    ⚠️  Queue nije 'sync' — email je STAVLJEN U RED.\n";
            echo "       Pokreni: php artisan queue:work --once\n\n";
        }

        Cache::put($warningKey, true, $end);

        $user->notify(new UsageWarning(
            planName:  $plan->name,
            used:      $periodUsed,
            limit:     $periodLimit,
            periodEnd: $end->toFormattedDateString(),
        ));

        echo "✅  Notifikacija poslana!\n";
        if ($queueConn === 'sync') {
            echo "    Email bi trebao odmah biti vidljiv na Mailtrapu.\n\n";
        }
    }
} else {
    echo "💡  Pokreni s opcijama:\n";
    echo "      php test-mail.php --fire            → pošalji email direktno\n";
    echo "      php test-mail.php --simulate         → simuliraj requestove do 80% + pošalji email\n";
    echo "      php test-mail.php --reset --simulate → resetiraj i simuliraj ponovo\n\n";
}
