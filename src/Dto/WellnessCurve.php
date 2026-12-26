<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\WellnessCriterion;
use App\Enum\WellnessRating;

/**
 * How an athlete rated a criterion over their check-ins (C2). App\Service\ProgressChartFactory makes it a
 * Chart.js chart.
 */
final readonly class WellnessCurve
{
    /**
     * @param non-empty-list<\DateTimeImmutable> $dates   when each session with a check-in started, the oldest first
     * @param non-empty-list<string>             $days    the name of the program day of each of these sessions
     * @param array<int, WellnessRating>         $ratings by position in $dates, without the check-ins that leave the criterion out
     */
    public function __construct(
        public WellnessCriterion $criterion,
        public array $dates,
        public array $days,
        public array $ratings,
    ) {
    }
}
