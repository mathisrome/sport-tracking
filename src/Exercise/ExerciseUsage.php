<?php

declare(strict_types=1);

namespace App\Exercise;

use App\Entity\Exercise;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Whether library exercises are referenced anywhere, asking every ExerciseUsageChecker once per
 * list (not once per exercise).
 */
class ExerciseUsage
{
    /**
     * @param iterable<ExerciseUsageChecker> $checkers
     */
    public function __construct(
        #[AutowireIterator(ExerciseUsageChecker::class)]
        private readonly iterable $checkers,
    ) {
    }

    public function isUsed(Exercise $exercise): bool
    {
        return [] !== $this->usedIds([$exercise]);
    }

    /**
     * @param iterable<Exercise> $exercises
     *
     * @return array<int, true> IDs of the used exercises, as keys
     */
    public function usedIds(iterable $exercises): array
    {
        $persisted = [];
        foreach ($exercises as $exercise) {
            if (null !== $exercise->getId()) {
                $persisted[] = $exercise;
            }
        }

        $used = [];
        if ([] === $persisted) {
            return $used;
        }

        foreach ($this->checkers as $checker) {
            foreach ($checker->findUsedExerciseIds($persisted) as $id) {
                $used[$id] = true;
            }
        }

        return $used;
    }
}
