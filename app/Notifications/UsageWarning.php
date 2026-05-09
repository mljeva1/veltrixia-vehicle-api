<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to a user when their API usage crosses 80% of their plan limit
 * for the current billing period.
 *
 * Dispatched as a queued notification from EnforcePlanLimits middleware.
 * A cache flag ensures the email is sent only once per billing period.
 */
class UsageWarning extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $planName,
        private readonly int    $used,
        private readonly int    $limit,
        private readonly string $periodEnd,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // Guard against unlimited plans where limit is 0
        $pct       = $this->limit > 0 ? round($this->used / $this->limit * 100) : 0;
        $remaining = max(0, $this->limit - $this->used);
        $appName   = config('app.name', 'Veltrixia');

        return (new MailMessage)
            ->subject("{$appName} · You've used {$pct}% of your {$this->planName} plan requests")
            ->greeting("Hi {$notifiable->name}!")
            ->line("You've used **{$this->used}** of your **{$this->limit}** monthly requests ({$pct}%).")
            ->line("You have **{$remaining}** requests remaining before your period resets on {$this->periodEnd}.")
            ->action('View Usage Dashboard', rtrim((string) config('app.frontend_url', config('app.url')), '/') . '/dashboard')
            ->line('To avoid service interruption, consider upgrading your plan.')
            ->salutation("The {$appName} Team");
    }
}
