<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\SessionExercise;
use App\Entity\SetLog;
use App\Enum\SetType;
use App\Repository\SessionExerciseRepository;

/**
 * "Semaine précédente" (§5.8): the sets the athlete did last time on an exercise of a session, shown
 * greyed in its set rows as a target. Taken from the latest completed session holding the same
 * library exercise: on the same day at the same letter first (Top Set / Back Off Set), else
 * anywhere, whatever the program. Work sets only: warm-ups are never shown.
 */
final readonly class PreviousSetsProvider
{
    public function __construct(
        private SessionExerciseRepository $sessionExerciseRepository,
    ) {
    }

    /**
     * @return array<int, SetLog> the previous work sets, by set number; none the first time
     */
    public function getWorkSets(SessionExercise $exercise): array
    {
        $previous = $this->sessionExerciseRepository->findPreviousOccurrence($exercise, true)
            ?? $this->sessionExerciseRepository->findPreviousOccurrence($exercise, false);
        if (!$previous instanceof SessionExercise) {
            return [];
        }

        $sets = [];
        foreach ($previous->getSetLogs(SetType::Work) as $set) {
            $sets[$set->getSetNumber()] = $set;
        }

        return $sets;
    }
}
