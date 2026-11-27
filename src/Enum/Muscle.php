<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Muscle groups targeted by an exercise or a prescription slot (§2, from the Excel).
 */
enum Muscle: string implements TranslatableInterface
{
    use TranslatableEnum;

    case Quadriceps = 'quadriceps';
    case Chest = 'chest';
    case Hamstrings = 'hamstrings';
    case Glutes = 'glutes';
    case Back = 'back';
    case Triceps = 'triceps';
    case Shoulders = 'shoulders';
    case Spinal = 'spinal';
    case Biceps = 'biceps';
    case Calves = 'calves';
    case Abs = 'abs';
    case Traps = 'traps';

    public function label(): TranslatableMessage
    {
        return match ($this) {
            self::Quadriceps => new TranslatableMessage('muscle.quadriceps'),
            self::Chest => new TranslatableMessage('muscle.chest'),
            self::Hamstrings => new TranslatableMessage('muscle.hamstrings'),
            self::Glutes => new TranslatableMessage('muscle.glutes'),
            self::Back => new TranslatableMessage('muscle.back'),
            self::Triceps => new TranslatableMessage('muscle.triceps'),
            self::Shoulders => new TranslatableMessage('muscle.shoulders'),
            self::Spinal => new TranslatableMessage('muscle.spinal'),
            self::Biceps => new TranslatableMessage('muscle.biceps'),
            self::Calves => new TranslatableMessage('muscle.calves'),
            self::Abs => new TranslatableMessage('muscle.abs'),
            self::Traps => new TranslatableMessage('muscle.traps'),
        };
    }
}
