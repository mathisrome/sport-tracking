<?php

declare(strict_types=1);

namespace App\Measurement;

use App\Enum\WeightUnit;

/**
 * A numeric load as the athlete typed it (§5.5, §8): the decimal value and its unit,
 * both persisted as-is so the value is shown back exactly in its own unit.
 *
 * No converted value (kg or lb) is ever stored: kg() converts on the fly for calculations
 * (stats, records) and in() for a viewer using another unit.
 */
final readonly class Load
{
    /** Most decimals a typed value (and so in()) can have. */
    public const int MAX_SCALE = 3;

    /** Up to 4 integer digits and MAX_SCALE decimals, "." or "," as separator. */
    private const string INPUT_PATTERN = '/^\d{1,4}(?:[.,]\d{1,3})?$/';

    /** Converted values are shown to a tenth: below plate precision, still readable. */
    private const int CONVERTED_SCALE = 1;

    /**
     * @param numeric-string $value canonical decimal: "." separator, no useless zeros
     */
    private function __construct(
        public string $value,
        public WeightUnit $unit,
    ) {
    }

    /**
     * @throws \InvalidArgumentException when the input is not a non-negative decimal
     */
    public static function fromInput(string $input, WeightUnit $unit): self
    {
        return self::tryFromInput($input, $unit)
            ?? throw new \InvalidArgumentException(\sprintf('"%s" is not a valid load.', $input));
    }

    public static function tryFromInput(string $input, WeightUnit $unit): ?self
    {
        $input = str_replace(' ', '', $input);
        if (1 !== preg_match(self::INPUT_PATTERN, $input)) {
            return null;
        }

        [$integer, $decimals] = explode('.', str_replace(',', '.', $input)) + [1 => ''];
        $integer = ltrim($integer, '0') ?: '0';
        $decimals = rtrim($decimals, '0');

        return new self('' === $decimals ? $integer : $integer.'.'.$decimals, $unit);
    }

    /**
     * The load in kilograms, converted on the fly for calculations (stats, records).
     */
    public function kg(): float
    {
        return $this->unit->toKg((float) $this->value);
    }

    /**
     * The value to show in $unit: the typed value itself in its own unit (no round trip
     * through kilograms), otherwise the conversion rounded to CONVERTED_SCALE.
     *
     * @return numeric-string
     */
    public function in(WeightUnit $unit): string
    {
        if ($unit === $this->unit) {
            return $this->value;
        }

        return (string) round($unit->fromKg($this->unit->toKg((float) $this->value)), self::CONVERTED_SCALE);
    }
}
