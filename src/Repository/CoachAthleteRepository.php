<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CoachAthlete;
use App\Entity\User;
use App\Enum\CoachAthleteStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CoachAthlete>
 */
class CoachAthleteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CoachAthlete::class);
    }

    /**
     * The athlete's current coaching link, if any (there is at most one, §3).
     */
    public function findActiveForAthlete(User $athlete): ?CoachAthlete
    {
        return $this->findOneBy(['athlete' => $athlete, 'status' => CoachAthleteStatus::Active]);
    }

    public function isActiveCoachOf(User $coach, User $athlete): bool
    {
        return $this->findActiveForAthlete($athlete)?->getCoach() === $coach;
    }
}
