<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\WorkoutSession;

/**
 * C1 · What a coach follows at a glance: their active athletes, and the latest sessions those completed.
 */
final readonly class CoachDashboard
{
    /**
     * @param list<CoachedAthleteRow> $athletes by name
     * @param list<WorkoutSession>    $sessions the latest first
     */
    public function __construct(
        public array $athletes,
        public array $sessions,
    ) {
    }
}
