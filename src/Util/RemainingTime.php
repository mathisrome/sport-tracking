<?php

declare(strict_types=1);

namespace App\Util;

use Symfony\Component\Translation\TranslatableMessage;

/**
 * How long is left before a deadline, "23 h" or "45 min": never more than what is left in hours, and at least
 * one minute. A duration rather than the deadline's time of day, which would need the user's time zone.
 */
final class RemainingTime
{
    public static function label(int $seconds): TranslatableMessage
    {
        return $seconds >= 3600
            ? new TranslatableMessage('remaining_time.hours', ['%hours%' => intdiv($seconds, 3600)])
            : new TranslatableMessage('remaining_time.minutes', ['%minutes%' => max(1, intdiv($seconds, 60))]);
    }
}
