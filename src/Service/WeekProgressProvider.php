<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\WeekProgress;
use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\ProgramWeek;
use App\Repository\WorkoutSessionRepository;

/**
 * The days done of the week an athlete plays (§6.2 A1, §6.3 C1). A day counts once its session is
 * completed in the current calendar week of the program: a week replayed because the next one is not
 * published starts again from zero (§5.3), and an abandoned session does not count.
 * The week number is the one frozen at launch: moving the program's start date afterwards shifts the count.
 */
final readonly class WeekProgressProvider
{
    public function __construct(
        private ProgramSchedule $schedule,
        private WorkoutSessionRepository $workoutSessionRepository,
    ) {
    }

    /**
     * Null while the program has no published week. With $since, only the sessions launched from then on count
     * (a coach reads none from before they coached the athlete).
     */
    public function for(Program $program, ?\DateTimeImmutable $since = null): ?WeekProgress
    {
        $week = $this->schedule->playedWeek($program);
        if (!$week instanceof ProgramWeek) {
            return null;
        }

        $doneIds = $this->workoutSessionRepository->findCompletedDayIds($week, $this->schedule->currentWeekNumber($program), $since);

        return new WeekProgress($week, array_values(array_filter(
            $week->getOrderedDays(),
            static fn (ProgramDay $day): bool => \in_array($day->getId(), $doneIds, true),
        )));
    }
}
