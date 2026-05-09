<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SubscriptionCancelled extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $planName,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $appName = config('app.name', 'Veltrixia');

        return (new MailMessage)
            ->subject("{$appName} · Your subscription has been cancelled")
            ->greeting("Hi {$notifiable->name}!")
            ->line("Your **{$this->planName}** subscription has been cancelled.")
            ->line('You can resubscribe at any time from your dashboard.')
            ->action('Go to Dashboard', rtrim((string) config('app.frontend_url', config('app.url')), '/') . '/dashboard')
            ->salutation("The {$appName} Team");
    }
}
