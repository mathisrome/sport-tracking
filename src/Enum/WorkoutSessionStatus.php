<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Lifecycle of a workout session (§5.5). A session left with ✕ stays in progress: it is paused, and
 * resumed from the home page.
 */
enum WorkoutSessionStatus: string implements TranslatableInterface
{
    use TranslatableEnum;

    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Abandoned = 'abandoned';

    /**
     * Variant of the Badge component showing the status (docs/ux-guidelines.md, "Badges").
     */
    public function badgeVariant(): string
    {
        return match ($this) {
            self::InProgress => 'info',
            self::Completed => 'success',
            self::Abandoned => 'warning',
        };
    }

    public function label(): TranslatableMessage
    {
        return match ($this) {
            self::InProgress => new TranslatableMessage('workout.status.in_progress'),
            self::Completed => new TranslatableMessage('workout.status.completed'),
            self::Abandoned => new TranslatableMessage('workout.status.abandoned'),
        };
    }
}
