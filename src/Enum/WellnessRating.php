<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * A rating of the check-in before a session (§5.5 WellnessCheckIn): the higher, the better, for every
 * criterion.
 */
enum WellnessRating: int implements TranslatableInterface
{
    use TranslatableEnum;

    case VeryBad = 1;
    case Bad = 2;
    case Average = 3;
    case Good = 4;
    case VeryGood = 5;

    public function label(): TranslatableMessage
    {
        return match ($this) {
            self::VeryBad => new TranslatableMessage('wellness.rating.1'),
            self::Bad => new TranslatableMessage('wellness.rating.2'),
            self::Average => new TranslatableMessage('wellness.rating.3'),
            self::Good => new TranslatableMessage('wellness.rating.4'),
            self::VeryGood => new TranslatableMessage('wellness.rating.5'),
        };
    }

    /**
     * The figure with its meaning ("4/5, good").
     */
    public function summary(): TranslatableMessage
    {
        return new TranslatableMessage('wellness.rating.summary', ['%value%' => $this->value, '%label%' => $this->label()]);
    }

    /**
     * The figure alone ("4/5"), for a table.
     */
    public function short(): TranslatableMessage
    {
        return new TranslatableMessage('wellness.rating.short', ['%value%' => $this->value]);
    }
}
