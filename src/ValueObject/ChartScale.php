<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * The vertical axis of a chart: round graduations that hold every value, and where a value sits
 * between the lowest and the highest one, as a percentage of the plot's height.
 */
final readonly class ChartScale
{
    /** About how many intervals the graduations make. */
    private const int INTERVALS = 3;

    /**
     * @param non-empty-list<float> $ticks the graduations, lowest first
     */
    private function __construct(
        public array $ticks,
    ) {
    }

    /**
     * For bars, whose length is read from zero.
     */
    public static function fromZero(float $max): self
    {
        return self::between(0.0, $max > 0.0 ? $max : 1.0);
    }

    /**
     * For a line, whose slope is what is read: only as low as the values need. A single value
     * has room above and below.
     */
    public static function around(float $min, float $max): self
    {
        if ($min < $max) {
            return self::between($min, $max);
        }

        return $max > 0.0 ? self::between($max * 0.9, $max * 1.1) : self::fromZero(0.0);
    }

    /**
     * 0 on the lowest graduation, 100 on the highest.
     */
    public function percent(float $value): float
    {
        $lowest = $this->ticks[0];

        return round(100 * ($value - $lowest) / ($this->ticks[\count($this->ticks) - 1] - $lowest), 2);
    }

    private static function between(float $min, float $max): self
    {
        $step = self::niceStep(($max - $min) / self::INTERVALS);
        // Rounded: 0.1 * 3 / 0.1 must not make one more graduation.
        $first = (int) floor(round($min / $step, 6));
        $last = max($first + 1, (int) ceil(round($max / $step, 6)));

        return new self(array_map(static fn (int $index): float => round($index * $step, 6), range($first, $last)));
    }

    /**
     * The first of 1, 2, 2.5, 5 or 10 times a power of ten that is at least $step.
     */
    private static function niceStep(float $step): float
    {
        $power = 10 ** floor(log10($step));
        foreach ([1, 2, 2.5, 5] as $factor) {
            if ($step <= $factor * $power * 1.000001) {
                return $factor * $power;
            }
        }

        return 10 * $power;
    }
}
