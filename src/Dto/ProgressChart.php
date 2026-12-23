<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * What the chart of an exercise's progression (A7) shows: the heaviest load and the volume of each week.
 * App\Service\ProgressChartFactory makes it a Chart.js chart.
 */
final readonly class ProgressChart
{
    /**
     * @param non-empty-list<ProgressWeek> $weeks the weeks with a numeric load, the oldest first
     */
    public function __construct(
        public array $weeks,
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
     * Weeks on the time axis, those without a session included.
     */
    public function span(): int
    {
        return $this->lastWeek()->index + 1;
    }
}
