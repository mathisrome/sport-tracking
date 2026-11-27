<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Lifecycle of a coach ↔ athlete link (§5.1): invited, then accepted, then ended by either side.
 */
enum CoachAthleteStatus: string implements TranslatableInterface
{
    use TranslatableEnum;

    case Pending = 'pending';
    case Active = 'active';
    case Ended = 'ended';

    public function label(): TranslatableMessage
    {
        return match ($this) {
            self::Pending => new TranslatableMessage('coach_athlete.status.pending'),
            self::Active => new TranslatableMessage('coach_athlete.status.active'),
            self::Ended => new TranslatableMessage('coach_athlete.status.ended'),
        };
    }
}
