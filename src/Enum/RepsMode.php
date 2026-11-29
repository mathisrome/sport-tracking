<?php

declare(strict_types=1);

namespace App\Enum;

use App\Entity\Prescription;

/**
 * How the reps of a prescription are given (C3 panel): a range (min–max), a fixed value (min only) or
 * AMRAP (none).
 */
enum RepsMode: string
{
    case Range = 'range';
    case Fixed = 'fixed';
    case Amrap = 'amrap';

    public static function of(Prescription $prescription): self
    {
        return match (true) {
            $prescription->isAmrap() => self::Amrap,
            null === $prescription->getRepsMax() => self::Fixed,
            default => self::Range,
        };
    }
}
