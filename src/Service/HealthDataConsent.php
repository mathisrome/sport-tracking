<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\SessionExercise;
use App\Entity\User;
use App\Entity\WellnessCheckIn;
use App\Entity\WorkoutSession;
use App\Repository\WorkoutSessionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * The athlete's consent to the app keeping what they say about their body (GDPR, art. 9): their check-ins and
 * their notes, on a session or an exercise. The rest (sets, RPE, duration) is the training log itself, kept without it.
 *
 * Refusing, or withdrawing a consent given, erases what was already kept: nothing else allows keeping it. The
 * coach's comments go too, since they may answer a note about a pain. A coach still comments without the consent: it
 * is about the training, and the form asks them to leave health out.
 */
final readonly class HealthDataConsent
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkoutSessionRepository $workoutSessionRepository,
        private ClockInterface $clock,
        private LockFactory $lockFactory,
    ) {
    }

    public function give(User $athlete): void
    {
        $athlete->answerHealthDataConsent(true, $this->clock->now());
        $this->entityManager->flush();
    }

    public function refuse(User $athlete): void
    {
        $this->locked($athlete, fn () => $this->entityManager->wrapInTransaction(function () use ($athlete): void {
            $athlete->answerHealthDataConsent(false, $this->clock->now());
            $this->erase($athlete);
        }));
    }

    /**
     * Every write of health data goes through here: under the athlete's lock, $write is told whether they consent
     * now, read again, so that nothing is stored after a withdrawal made meanwhile on another device.
     *
     * @template T
     *
     * @param callable(bool): T $write
     *
     * @return T
     */
    public function locked(User $athlete, callable $write): mixed
    {
        $lock = $this->lockFactory->createLock(WorkoutSessionRecorder::lockName($athlete));
        $lock->acquire(true);

        try {
            $this->entityManager->refresh($athlete);

            return $write($athlete->hasHealthDataConsent());
        } finally {
            $lock->release();
        }
    }

    /**
     * Whether refusing would erase something: it is then confirmed first.
     */
    public function hasData(User $athlete): bool
    {
        return $this->workoutSessionRepository->hasHealthData($athlete);
    }

    private function erase(User $athlete): void
    {
        $sessions = \sprintf('SELECT s.id FROM %s s JOIN s.programDay d JOIN d.week w JOIN w.program p WHERE p.athlete = :athlete', WorkoutSession::class);
        $ids = $this->entityManager->createQuery($sessions)->setParameter('athlete', $athlete)->getSingleColumnResult();

        foreach ([
            \sprintf('DELETE FROM %s c WHERE c.session IN (:sessions)', WellnessCheckIn::class),
            \sprintf('UPDATE %s e SET e.athleteNote = NULL WHERE e.session IN (:sessions)', SessionExercise::class),
            \sprintf('UPDATE %s o SET o.athleteNote = NULL, o.coachComment = NULL, o.coachCommentedAt = NULL WHERE o.id IN (:sessions)', WorkoutSession::class),
        ] as $query) {
            $this->entityManager->createQuery($query)->setParameter('sessions', $ids)->execute();
        }
    }
}
