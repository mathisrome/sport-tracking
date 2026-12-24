<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\SessionHistoryFilter;
use App\Dto\SessionHistoryWeek;
use App\Entity\Program;
use App\Entity\User;
use App\Repository\ProgramRepository;
use App\Repository\WorkoutSessionRepository;

/**
 * An athlete's own sessions by calendar week (A6), the latest first. The week is the one of the launch, Monday to
 * Sunday; a week without any session is left out.
 */
final readonly class SessionHistoryProvider
{
    public function __construct(
        private WorkoutSessionRepository $workoutSessionRepository,
        private ProgramRepository $programRepository,
    ) {
    }

    /**
     * @return list<SessionHistoryWeek>
     */
    public function weeks(User $athlete, SessionHistoryFilter $filter): array
    {
        $byMonday = [];
        foreach ($this->workoutSessionRepository->findForAthlete($athlete, $filter->status, $filter->program) as $session) {
            $byMonday[$session->getStartedAt()->modify('monday this week')->format('Y-m-d')][] = $session;
        }

        $weeks = [];
        foreach ($byMonday as $monday => $sessions) {
            $weeks[] = new SessionHistoryWeek(new \DateTimeImmutable($monday), $sessions);
        }

        return $weeks;
    }

    /**
     * The programs to filter on: those with at least one session.
     *
     * @return list<Program>
     */
    public function programs(User $athlete): array
    {
        return $this->programRepository->findPlayedBy($athlete);
    }
}
