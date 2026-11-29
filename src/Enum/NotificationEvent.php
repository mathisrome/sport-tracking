<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Notifications an athlete chooses the channels of in their profile (§6.1, §8). The rest timer
 * reminders are push only and not configurable.
 */
enum NotificationEvent: string implements TranslatableInterface
{
    use TranslatableEnum;

    case WeekPublished = 'week_published';
    case CoachComment = 'coach_comment';

    public function label(): TranslatableMessage
    {
        return match ($this) {
            self::WeekPublished => new TranslatableMessage('notification_event.week_published'),
            self::CoachComment => new TranslatableMessage('notification_event.coach_comment'),
        };
    }

    /**
     * Channels used until the user changes them: push + mail for both events (§8).
     *
     * @return list<NotificationChannel>
     */
    public function defaultChannels(): array
    {
        return NotificationChannel::cases();
    }
}
