<?php

declare(strict_types=1);

namespace App\Dto;

use App\ValueObject\ChartScale;

/**
 * The curves of an exercise's progression (A7): the heaviest load and the volume of each week, one above
 * the other on the same time axis, each with its own scale.
 */
final readonly class ProgressChart
{
    /** From this many weeks on, the dots would touch each other on a phone: the line alone. */
    private const int MAX_WEEKS_WITH_DOTS = 30;

    /**
     * @param non-empty-list<ProgressWeek> $weeks the weeks with a numeric load, the oldest first
     */
    public function __construct(
        public array $weeks,
        /** Weeks on the time axis, those without a session included. */
        public int $span,
        public ChartScale $loadScale,
        public ChartScale $volumeScale,
        /** Older weeks are left out. */
        public bool $truncated,
    ) {
    }

    public function firstWeek(): ProgressWeek
    {
        return $this->weeks[0];
    }

    public function lastWeek(): ProgressWeek
    {
        return $this->weeks[\count($this->weeks) - 1];
    }

    /**
     * The load line, as the points of an SVG polyline in a 100 × 100 box (y goes down).
     */
    public function linePoints(): string
    {
        return implode(' ', array_map(static fn (ProgressWeek $week): string => $week->x.','.(100 - $week->loadY), $this->weeks));
    }

    public function hasDots(): bool
    {
        return $this->span < self::MAX_WEEKS_WITH_DOTS;
    }

    /**
     * The width of a volume bar, as a percentage of the plot: most of its week, with air around.
     */
    public function barWidth(): float
    {
        return round(70 / $this->span, 3);
    }
}
