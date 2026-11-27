<?php

declare(strict_types=1);

namespace App\Exercise;

use App\Entity\Exercise;
use App\Entity\User;
use App\Enum\ExerciseScope;
use App\Enum\Locale;
use App\Enum\Muscle;
use App\Repository\ExerciseRepository;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * The exercise library (C5) as seen by a coach: the global exercises (read-only) plus their own
 * private ones. The admin screen on the global library is #10.
 *
 * The rights shown per row mirror ExerciseVoter, computed once for the whole table: the controller
 * still checks the voter on every edit / delete.
 */
final readonly class ExerciseLibrary
{
    public function __construct(
        private ExerciseRepository $exercises,
        private ExerciseUsage $usage,
        private LocaleSwitcher $localeSwitcher,
    ) {
    }

    /**
     * @return list<ExerciseRow>
     */
    public function rows(User $coach, ExerciseFilter $filter): array
    {
        $locale = Locale::tryFrom($this->localeSwitcher->getLocale()) ?? Locale::Fr;
        $exercises = $this->exercises->findForLibrary($coach, $filter, $locale);
        $used = $this->usage->usedIds(array_filter($exercises, static fn (Exercise $exercise): bool => $exercise->isOwnedBy($coach)));

        return array_map(
            static fn (Exercise $exercise): ExerciseRow => new ExerciseRow(
                id: (int) $exercise->getId(),
                name: $exercise->getName($locale),
                primaryMuscle: $exercise->getPrimaryMuscle(),
                secondaryMuscles: $exercise->getSecondaryMuscles(),
                scope: $exercise->isGlobal() ? ExerciseScope::Global : ExerciseScope::Private,
                video: $exercise->getVideo(),
                editable: $exercise->isOwnedBy($coach),
                used: isset($used[$exercise->getId()]),
            ),
            $exercises,
        );
    }

    /**
     * A new private exercise of $coach. The primary muscle is required, so the form starts on the
     * first one.
     */
    public function newExercise(User $coach): Exercise
    {
        return new Exercise($coach, Muscle::cases()[0]);
    }
}
