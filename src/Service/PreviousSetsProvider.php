<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\PreviousPerformance;
use App\Entity\SessionExercise;
use App\Entity\User;
use App\Enum\SetType;
use App\Repository\SessionExerciseRepository;

/**
 * "Semaine précédente" (§5.8): what the athlete did last time on an exercise of a session, shown on
 * demand in its "Last session" drawer and compared with on the coach's review (SessionReviewProvider).
 * Taken from the latest completed session launched before that one and holding the same library exercise: on the same day at the same letter first (Top Set / Back Off Set), else
 * anywhere, whatever the program. Work sets only: warm-ups are never shown.
 */
final readonly class PreviousSetsProvider
{
    public function __construct(
        private SessionExerciseRepository $sessionExerciseRepository,
    ) {
    }

    /**
     * Null the first time the athlete does the exercise, or when $viewer, their coach, may read no earlier
     * session of it.
     */
    public function getPreviousPerformance(SessionExercise $exercise, User $viewer): ?PreviousPerformance
    {
        $previous = $this->sessionExerciseRepository->findPreviousOccurrence($exercise, true, $viewer)
            ?? $this->sessionExerciseRepository->findPreviousOccurrence($exercise, false, $viewer);
        if (!$previous instanceof SessionExercise) {
            return null;
        }
        $session = $previous->getSession();

        return new PreviousPerformance(
            $session->getFinishedAt() ?? $session->getStartedAt(),
            $previous->getSetLogs(SetType::Work),
            $previous->getAthleteNote(),
        );
    }
}
