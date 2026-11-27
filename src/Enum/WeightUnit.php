<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Unit a load is typed and displayed in (§8): the profile choice of each user.
 * Calculations (stats, records) are always done in kilograms. The case value ("kg", "lb")
 * is also the unit symbol, the same in every language.
 */
enum WeightUnit: string implements TranslatableInterface
{
    use TranslatableEnum;

    case Kg = 'kg';
    case Lb = 'lb';

    /** International avoirdupois pound, exact by definition. */
    public const float KG_PER_LB = 0.45359237;

    public function toKg(float $value): float
    {
        return match ($this) {
            self::Kg => $value,
            self::Lb => $value * self::KG_PER_LB,
        };
    }

    public function fromKg(float $kg): float
    {
        return match ($this) {
            self::Kg => $kg,
            self::Lb => $kg / self::KG_PER_LB,
        };
    }

    public function label(): TranslatableMessage
    {
        return match ($this) {
            self::Kg => new TranslatableMessage('weight_unit.kg'),
            self::Lb => new TranslatableMessage('weight_unit.lb'),
        };
    }
}
