<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\TodayWorkout;
use App\Entity\Program;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Repository\ProgramRepository;

/**
 * The home page's training card (§4 journey 2): resume today's session in progress, or launch a day of
 * the week played in the athlete's active program.
 */
final readonly class TodayWorkoutProvider
{
    public function __construct(
        private WorkoutSessionRecorder $recorder,
        private ProgramRepository $programRepository,
        private ProgramSchedule $schedule,
    ) {
    }

    public function for(User $athlete): TodayWorkout
    {
        $inProgress = $this->recorder->resumable($athlete);
        if ($inProgress instanceof WorkoutSession) {
            return new TodayWorkout($inProgress);
        }

        $program = $this->programRepository->findActiveFor($athlete);

        return new TodayWorkout(week: $program instanceof Program ? $this->schedule->playedWeek($program) : null);
    }
}
