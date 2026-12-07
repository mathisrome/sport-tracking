<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\ProgramDay;
use App\Entity\ProgramWeek;
use App\Entity\WorkoutSession;

/**
 * What the home page offers an athlete to train (§4 journey 2): the paused session to resume, or
 * otherwise the days of the week they play, each one to launch.
 */
final readonly class TodayWorkout
{
    public function __construct(
        public ?WorkoutSession $inProgress = null,
        public ?ProgramWeek $week = null,
    ) {
    }

    /**
     * @return list<ProgramDay>
     */
    public function days(): array
    {
        return $this->inProgress instanceof WorkoutSession ? ([]) : $this->week?->getOrderedDays() ?? [];
    }
}
