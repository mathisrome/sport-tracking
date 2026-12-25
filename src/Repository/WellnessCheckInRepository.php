<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use App\Entity\WellnessCheckIn;
use App\Entity\WorkoutSession;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<WellnessCheckIn>
 */
class WellnessCheckInRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WellnessCheckIn::class);
    }

    /**
     * How the athlete felt before $session; null when they passed the check-in.
     */
    public function findForSession(WorkoutSession $session): ?WellnessCheckIn
    {
        return $this->findOneBy(['session' => $session]);
    }

    /**
     * The athlete's check-ins, the latest session's first.
     *
     * @return list<WellnessCheckIn>
     */
    public function findForAthlete(User $athlete): array
    {
        $qb = $this->createQueryBuilder('c')
            ->addSelect('s')
            ->join('c.session', 's')
            ->orderBy('s.startedAt', \SortDirection::Descending)
            ->addOrderBy('s.id', \SortDirection::Descending);

        /* @var list<WellnessCheckIn> */
        return WorkoutSessionRepository::whereAthlete($qb, 's', $athlete)->addSelect('d', 'w', 'p')->getQuery()->getResult();
    }
}
