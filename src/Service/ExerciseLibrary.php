<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\ExerciseFilter;
use App\Dto\ExerciseOption;
use App\Dto\ExerciseRow;
use App\Entity\Exercise;
use App\Entity\User;
use App\Enum\ExerciseScope;
use App\Enum\Locale;
use App\Enum\Muscle;
use App\Repository\ExerciseRepository;
use App\Security\Voter\ExerciseVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * The exercise library (C5) of a coach (§3, §6.4): their private exercises, shown with the global ones,
 * which only an admin changes. An owner of null is the global library alone.
 *
 * The actions shown per row come from ExerciseVoter (EDIT checks roles and ownership only); the
 * usage that forbids a deletion is read once for the whole table.
 */
final readonly class ExerciseLibrary
{
    public function __construct(
        private ExerciseRepository $exerciseRepository,
        private ExerciseUsage $usage,
        private LocaleSwitcher $localeSwitcher,
        private AuthorizationCheckerInterface $authorizationChecker,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Owner of the library $viewer reads: themselves for a coach, an admin included (only coaches keep
     * private exercises in V1), null (the global library alone) for an athlete.
     */
    public function owner(User $viewer): ?User
    {
        return $this->authorizationChecker->isGranted(User::ROLE_COACH) ? $viewer : null;
    }

    /**
     * @return list<ExerciseRow>
     */
    public function rows(?User $owner, ExerciseFilter $filter): array
    {
        $locale = Locale::resolve($this->localeSwitcher->getLocale());
        $exercises = $this->exerciseRepository->findVisibleTo($owner, $filter, $locale);
        $editable = array_filter($exercises, fn (Exercise $exercise): bool => $this->authorizationChecker->isGranted(ExerciseVoter::EDIT, $exercise));
        $used = $this->usage->usedIds($editable);

        return array_map(
            static fn (Exercise $exercise): ExerciseRow => new ExerciseRow(
                id: (int) $exercise->getId(),
                name: $exercise->getDisplayName($locale),
                primaryMuscle: $exercise->getPrimaryMuscle(),
                secondaryMuscles: $exercise->getSecondaryMuscles(),
                scope: $exercise->isGlobal() ? ExerciseScope::Global : ExerciseScope::Private,
                video: $exercise->getVideo(),
                editable: \in_array($exercise, $editable, true),
                used: isset($used[$exercise->getId()]),
            ),
            $exercises,
        );
    }

    /**
     * The exercises $author may prescribe in a program, by name in the viewer's language: the global
     * library, plus a coach's private exercises.
     *
     * @return list<ExerciseOption>
     */
    public function options(User $author): array
    {
        $locale = Locale::resolve($this->localeSwitcher->getLocale());

        return array_map(
            static fn (Exercise $exercise): ExerciseOption => new ExerciseOption((int) $exercise->getId(), $exercise->getDisplayName($locale), $exercise->getPrimaryMuscle()),
            $this->exerciseRepository->findVisibleTo($this->owner($author), new ExerciseFilter(), $locale),
        );
    }

    /**
     * A new exercise: private for a coach; for an admin, in the library their list shows ($listed), else
     * global, and they may pick the other one (ExerciseType). The primary muscle is required, so the form starts on the first one.
     */
    public function newExercise(User $viewer, ?ExerciseScope $listed = null): Exercise
    {
        $global = ExerciseScope::Private !== $listed && $this->authorizationChecker->isGranted(User::ROLE_ADMIN);

        return new Exercise($global ? null : $viewer, Muscle::cases()[0]);
    }

    /**
     * Stores a new or edited exercise. Access is the caller's (ExerciseVoter CREATE / EDIT).
     */
    public function save(Exercise $exercise): void
    {
        $this->entityManager->persist($exercise);
        $this->entityManager->flush();
    }

    /**
     * Deletes an exercise. Access is the caller's: ExerciseVoter DELETE refuses one that is used.
     */
    public function delete(Exercise $exercise): void
    {
        $this->entityManager->remove($exercise);
        $this->entityManager->flush();
    }
}
