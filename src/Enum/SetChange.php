<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * How a work set compares with the same set of the previous session (C4, §5.8): the load, then the reps
 * at equal load, then the time at equal reps.
 */
enum SetChange: string implements TranslatableInterface
{
    use TranslatableEnum;

    case Up = 'up';
    case Down = 'down';
    case Equal = 'equal';

    public function label(): TranslatableMessage
    {
        return match ($this) {
            self::Up => new TranslatableMessage('workout.review.change.up'),
            self::Down => new TranslatableMessage('workout.review.change.down'),
            self::Equal => new TranslatableMessage('workout.review.change.equal'),
        };
    }
}
