<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\CoachDashboard;
use App\Dto\CoachedAthleteRow;
use App\Entity\CoachAthlete;
use App\Entity\Program;
use App\Entity\User;
use App\Repository\CoachAthleteRepository;
use App\Repository\ProgramRepository;
use App\Repository\WorkoutSessionRepository;

/**
 * The coach's dashboard (§6.3 C1): their active athletes, with their program, their week and their last
 * session, and the latest completed sessions. Only active links count: nothing of a former athlete, of
 * a pending invitation or of another coach's athlete is read, nor what an athlete does outside the programs the
 * coach wrote, or did before they coached them.
 */
final readonly class CoachDashboardProvider
{
    public const int RECENT_SESSIONS = 10;

    public function __construct(
        private CoachAthleteRepository $coachAthleteRepository,
        private ProgramRepository $programRepository,
        private WorkoutSessionRepository $workoutSessionRepository,
        private WeekProgressProvider $weekProgressProvider,
    ) {
    }

    public function for(User $coach): CoachDashboard
    {
        $programs = $this->programRepository->findActiveByAthleteOf($coach);
        $lastSessions = $this->workoutSessionRepository->findLastCompletedAtByAthleteOf($coach);

        return new CoachDashboard(
            array_map(
                function (CoachAthlete $link) use ($programs, $lastSessions): CoachedAthleteRow {
                    $athlete = $link->getAthlete();
                    \assert($athlete instanceof User);
                    $id = (int) $athlete->getId();
                    $program = $programs[$id] ?? null;

                    return new CoachedAthleteRow(
                        $id,
                        $athlete->getDisplayName(),
                        $program?->getName(),
                        $program instanceof Program ? $this->weekProgressProvider->for($program, $link->getAcceptedAt()) : null,
                        $lastSessions[$id] ?? null,
                    );
                },
                $this->coachAthleteRepository->findActiveForCoach($coach),
            ),
            $this->workoutSessionRepository->findLatestCompletedOfAthletesOf($coach, self::RECENT_SESSIONS),
        );
    }
}
