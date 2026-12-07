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
 * The exercise library (C5) of the user who manages one (§3, §6.4), designated by its owner:
 * - a coach: their private library, shown with the global exercises (read-only);
 * - the admin: the global library (owner null), with full rights: the same screen, no private scope.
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
     * Owner of the library $viewer manages: themselves for a coach (only coaches keep private
     * exercises in V1), null (the global library) for the admin. A user who is both manages their
     * private library here; the voter still lets them edit the global exercises.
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
     * A new exercise of the library $viewer manages (see owner()). The primary muscle is required,
     * so the form starts on the first one.
     */
    public function newExercise(User $viewer): Exercise
    {
        return new Exercise($this->owner($viewer), Muscle::cases()[0]);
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
