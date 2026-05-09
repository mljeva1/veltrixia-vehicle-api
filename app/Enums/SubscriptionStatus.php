<?php

namespace App\Enums;

enum SubscriptionStatus: string
{
    case Active            = 'active';
    case Trialing          = 'trialing';
    case PastDue           = 'past_due';
    case Canceled          = 'canceled';
    case Incomplete        = 'incomplete';
    case IncompleteExpired = 'incomplete_expired';
    case Unpaid            = 'unpaid';
    case Paused            = 'paused';

    public function isAccessible(): bool
    {
        return in_array($this, [self::Active, self::Trialing], true);
    }
}
