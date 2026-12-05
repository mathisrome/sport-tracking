<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Kind of a logged set (§5.5): warm-up sets are optional, numbered apart from the work sets, and left
 * out of the volume, the stats, the records and the "previous week".
 */
enum SetType: string implements TranslatableInterface
{
    use TranslatableEnum;

    case Warmup = 'warmup';
    case Work = 'work';

    public function label(): TranslatableMessage
    {
        return match ($this) {
            self::Warmup => new TranslatableMessage('workout.set_type.warmup'),
            self::Work => new TranslatableMessage('workout.set_type.work'),
        };
    }
}
