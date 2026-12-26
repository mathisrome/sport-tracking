<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Notes that a person uses their account, which keeps it from being deleted for inactivity (InactiveAccounts).
 */
final readonly class ActivityRecorder
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Writes at most once a day per account, or at once when its deletion was announced.
     */
    public function record(User $user, \DateTimeImmutable $now = new \DateTimeImmutable()): void
    {
        if (!$user->getInactivityWarnedAt() instanceof \DateTimeImmutable && $user->getLastActiveAt()->format('Y-m-d') === $now->format('Y-m-d')) {
            return;
        }

        $user->recordActivity($now);
        $this->entityManager->flush();
    }
}
