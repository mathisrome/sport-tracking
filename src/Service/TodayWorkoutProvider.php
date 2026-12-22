<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\MuscleVolume;
use App\Dto\SuggestedWorkout;
use App\Dto\TodayWorkout;
use App\Dto\WeekProgress;
use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\Muscle;
use App\Repository\ProgramRepository;
use App\Repository\WorkoutSessionRepository;

/**
 * The home page's training part (§4 journey 2, §6.2 A1): resume today's session in progress, or launch the
 * next day not done of the week played in the athlete's active program; the week's progress and the last
 * completed session go with either.
 */
final readonly class TodayWorkoutProvider
{
    public function __construct(
        private WorkoutSessionRecorder $recorder,
        private ProgramRepository $programRepository,
        private WorkoutSessionRepository $workoutSessionRepository,
        private WeekProgressProvider $weekProgressProvider,
        private MuscleVolumeCalculator $muscleVolumeCalculator,
        private WorkoutDurationEstimator $durationEstimator,
    ) {
    }

    public function for(User $athlete): TodayWorkout
    {
        $inProgress = $this->recorder->resumable($athlete);
        $progress = $this->progress($athlete);
        $next = $inProgress instanceof WorkoutSession ? null : $progress?->nextDay();

        return new TodayWorkout(
            $inProgress,
            $progress,
            $next instanceof ProgramDay ? $this->suggest($next) : null,
            $this->workoutSessionRepository->findLastCompletedFor($athlete),
        );
    }

    /**
     * Null without an active program, a published week, or a day in it: there is nothing to progress in.
     */
    private function progress(User $athlete): ?WeekProgress
    {
        $program = $this->programRepository->findActiveFor($athlete);
        $progress = $program instanceof Program ? $this->weekProgressProvider->for($program) : null;

        return 0 === $progress?->planned() ? null : $progress;
    }

    private function suggest(ProgramDay $day): SuggestedWorkout
    {
        return new SuggestedWorkout(
            $day,
            $day->getExercises()->count(),
            array_map(static fn (MuscleVolume $volume): Muscle => $volume->muscle, $this->muscleVolumeCalculator->forDay($day)->muscles),
            $this->durationEstimator->minutes($day),
        );
    }
}
