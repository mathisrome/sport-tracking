<?php

declare(strict_types=1);

namespace App\Exercise;

use App\Entity\Exercise;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Something that may reference a library exercise (a prescription, a logged session…). An exercise
 * can only be deleted when no checker reports it as used (C5).
 *
 * Implement it next to each entity that points to Exercise (e.g. the ProgramExercise and
 * SessionExercise repositories), with one query for the whole list (WHERE exercise IN (:exercises)):
 * autoconfiguration registers it in ExerciseUsage.
 */
#[AutoconfigureTag]
interface ExerciseUsageChecker
{
    /**
     * @param list<Exercise> $exercises persisted exercises
     *
     * @return list<int> IDs of those that are used
     */
    public function findUsedExerciseIds(array $exercises): array;
}
