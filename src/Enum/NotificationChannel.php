<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Way a notification reaches the user (§8): Web Push on their devices, or an email.
 */
enum NotificationChannel: string implements TranslatableInterface
{
    use TranslatableEnum;

    case Push = 'push';
    case Email = 'email';

    public function label(): TranslatableMessage
    {
        return match ($this) {
            self::Push => new TranslatableMessage('notification_channel.push'),
            self::Email => new TranslatableMessage('notification_channel.email'),
        };
    }
}
