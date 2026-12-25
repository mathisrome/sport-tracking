<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Exercise;
use App\Entity\ProgramExercise;
use App\Entity\SessionExercise;
use App\Entity\User;
use App\Enum\Role;
use App\Repository\ExerciseRepository;
use App\Repository\ProgramExerciseRepository;
use App\Repository\SessionExerciseRepository;
use App\Repository\UserRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * Deletes a user's account for good (GDPR: the user's own request from their profile, or
 * two years without using it, InactiveAccounts). The row is
 * really deleted, not anonymised: nothing has to keep pointing to the person, and a deleted account
 * can no longer log in since its email no longer exists.
 *
 * What happens to the data linked to the account:
 * - their profile, photo (file included), coaching links (as coach or athlete, invitations included),
 *   the programs they follow and their sessions and sets: deleted (database cascade), it is their data;
 * - the programs they wrote for other athletes: kept for those athletes, with no author
 *   (Program::$author ON DELETE SET NULL), with the sessions already played on them;
 * - their private exercises: deleted, except those prescribed or played in another athlete's program,
 *   which that athlete keeps as their own private copy (Exercise::copyFor()), so that their programs
 *   and history stay whole.
 *
 * The last active admin cannot delete their account (isLastAdmin(), UserVoter::DELETE_ACCOUNT).
 */
final readonly class AccountEraser
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserRepository $userRepository,
        private ExerciseRepository $exerciseRepository,
        private ProgramExerciseRepository $programExerciseRepository,
        private SessionExerciseRepository $sessionExerciseRepository,
        private AvatarStorage $avatarStorage,
        private LockFactory $lockFactory,
    ) {
    }

    /**
     * Whether $user is the platform's last active admin: deleting them would leave nobody to manage it.
     */
    public function isLastAdmin(User $user): bool
    {
        return Role::Admin === $user->getRole() && 0 === $this->userRepository->countActiveAdminsOtherThan($user);
    }

    /**
     * @param ?\Closure(User): bool $condition checked just before, on the account read again and locked: false
     *                                         keeps it
     *
     * @return bool whether the account was deleted
     */
    public function erase(User $user, ?\Closure $condition = null): bool
    {
        // Two admins deleting their accounts at once would each see the other and leave none.
        $lock = $this->lockFactory->createLock('account-erase');
        $lock->acquire(true);

        try {
            if ($this->isLastAdmin($user)) {
                throw new \LogicException('The last admin cannot delete their account.');
            }

            $erased = $this->entityManager->wrapInTransaction(function () use ($user, $condition): bool {
                if ($condition instanceof \Closure) {
                    $this->entityManager->refresh($user, LockMode::PESSIMISTIC_WRITE);
                    if (!$condition($user)) {
                        return false;
                    }
                }

                $this->handOverPrivateExercises($user);
                $this->entityManager->remove($user);
                $this->entityManager->flush();

                return true;
            });
        } finally {
            $lock->release();
        }

        // Once the account is gone: a failed deletion keeps its photo.
        if ($erased) {
            $this->avatarStorage->remove($user);
        }

        return $erased;
    }

    /**
     * Gives each athlete who uses one of $owner's private exercises (in a program $owner wrote for
     * them, or in a session played on it) a copy of their own, and points their rows to it: the
     * original then goes with the account.
     */
    private function handOverPrivateExercises(User $owner): void
    {
        $uses = [
            ProgramExercise::class => $this->programExerciseRepository->findUsesOfPrivateExercisesByOthers($owner),
            SessionExercise::class => $this->sessionExerciseRepository->findUsesOfPrivateExercisesByOthers($owner),
        ];

        /** @var array<string, Exercise> $copies by "exercise id:athlete id" */
        $copies = [];
        /** @var array<class-string, array<string, list<int>>> $rows row ids by class, then by copy */
        $rows = [];
        foreach ($uses as $class => $classUses) {
            foreach ($classUses as $use) {
                $key = (int) $use['exercise'].':'.(int) $use['athlete'];
                $copies[$key] ??= $this->copyFor((int) $use['exercise'], (int) $use['athlete']);
                $rows[$class][$key][] = (int) $use['id'];
            }
        }

        if ([] === $copies) {
            return;
        }

        $this->entityManager->flush();

        foreach ($rows as $class => $byCopy) {
            foreach ($byCopy as $key => $ids) {
                $this->entityManager
                    ->createQuery(\sprintf('UPDATE %s r SET r.exercise = :copy WHERE r.id IN (:ids)', $class))
                    ->setParameter('copy', $copies[$key])
                    ->setParameter('ids', $ids)
                    ->execute();
            }
        }
    }

    /**
     * The athlete's copy of the exercise: one they already own under the same name (names are unique
     * per owner), else a new one.
     */
    private function copyFor(int $exerciseId, int $athleteId): Exercise
    {
        $exercise = $this->exerciseRepository->find($exerciseId) ?? throw new \LogicException('The exercise was just found in use.');
        $athlete = $this->userRepository->find($athleteId) ?? throw new \LogicException('The athlete was just found.');

        foreach (['nameFr' => $exercise->getNameFr(), 'nameEn' => $exercise->getNameEn()] as $field => $name) {
            if (null !== $name && null !== $existing = $this->exerciseRepository->findOneBy(['owner' => $athlete, $field => $name])) {
                return $existing;
            }
        }

        $copy = $exercise->copyFor($athlete);
        $this->entityManager->persist($copy);

        return $copy;
    }
}
