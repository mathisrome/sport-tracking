<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\CoachAthlete;
use App\Entity\User;
use App\Repository\CoachAthleteRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Whether an athlete has to give the RPE of their work sets: as soon as they (profile) or their current coach
 * (athlete's page) asked for it. The coach's choice ends with the link, the athlete's own one stays.
 */
final class RpeRequirement implements ResetInterface
{
    /** @var array<int, ?CoachAthlete> active link by athlete id, read once per request: each set row of a session asks */
    private array $links = [];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CoachAthleteRepository $coachAthleteRepository,
    ) {
    }

    public function isRequiredFor(User $athlete): bool
    {
        return $athlete->isRpeRequired() || $this->isRequiredByCoach($athlete);
    }

    public function isRequiredByCoach(User $athlete): bool
    {
        $id = (int) $athlete->getId();
        if (!\array_key_exists($id, $this->links)) {
            $this->links[$id] = $this->coachAthleteRepository->findActiveForAthlete($athlete);
        }
        $link = $this->links[$id];

        return $link instanceof CoachAthlete && $link->isActive() && $link->isRpeRequired();
    }

    /**
     * The coach's choice for this athlete only. Rights are checked by the caller (CoachAthleteVoter::REQUIRE_RPE).
     */
    public function saveCoachChoice(CoachAthlete $link, bool $required): void
    {
        $link->setRpeRequired($required);
        $this->entityManager->flush();
    }

    public function reset(): void
    {
        $this->links = [];
    }
}
