<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\WellnessCheckInData;
use App\Entity\SessionExercise;
use App\Entity\WellnessCheckIn;
use App\Entity\WorkoutSession;
use App\Enum\SetType;
use App\Enum\WellnessCriterion;
use App\Repository\WellnessCheckInRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * How the athlete feels before a session (§4 journey 2, A3), which they may pass. Rights are checked by
 * the caller (WorkoutSessionVoter::PLAY). Never offered nor kept without the athlete's consent (HealthDataConsent).
 */
final readonly class WellnessCheckInRecorder
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WellnessCheckInRepository $wellnessCheckInRepository,
        private LockFactory $lockFactory,
    ) {
    }

    /**
     * Whether launching $session opens the check-in first: "before the session", so until a first set is
     * logged, and not once it is given.
     */
    public function isOffered(WorkoutSession $session): bool
    {
        return $session->isInProgress()
            && $session->getAthlete()->hasHealthDataConsent()
            && !array_any($session->getExercises(), $this->hasSets(...))
            && !$this->isGiven($session);
    }

    public function isGiven(WorkoutSession $session): bool
    {
        return $this->wellnessCheckInRepository->findForSession($session) instanceof WellnessCheckIn;
    }

    /**
     * Stores the check-in of $session, or corrects it. One left empty is the same as passing: none is kept.
     * Under the athlete's lock: a double tap doesn't create it twice.
     *
     * @return bool whether the session has a check-in now
     */
    public function save(WorkoutSession $session, WellnessCheckInData $data): bool
    {
        if (!$session->getAthlete()->hasHealthDataConsent()) {
            throw new \LogicException('The athlete has not consented to their health data being kept.');
        }

        $lock = $this->lockFactory->createLock(WorkoutSessionRecorder::lockName($session->getAthlete()));
        $lock->acquire(true);

        try {
            $checkIn = $this->wellnessCheckInRepository->findForSession($session);
            if ($data->isEmpty()) {
                if ($checkIn instanceof WellnessCheckIn) {
                    $this->entityManager->remove($checkIn);
                    $this->entityManager->flush();
                }

                return false;
            }

            $checkIn ??= new WellnessCheckIn($session);
            foreach (WellnessCriterion::cases() as $criterion) {
                $checkIn->rate($criterion, $data->getRating($criterion));
            }
            $checkIn->setNote($data->note);
            $this->entityManager->persist($checkIn);
            $this->entityManager->flush();

            return true;
        } finally {
            $lock->release();
        }
    }

    private function hasSets(SessionExercise $exercise): bool
    {
        return array_any(SetType::cases(), static fn (SetType $type): bool => [] !== $exercise->getSetLogs($type));
    }
}
