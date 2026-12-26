<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use App\Entity\WellnessCheckIn;
use App\Entity\WorkoutSession;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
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
        /* @var list<WellnessCheckIn> */
        return $this->forAthlete($athlete)->getQuery()->getResult();
    }

    /**
     * The athlete's check-ins before the sessions their coach may read (CoachAthleteRepository::whereSessionFollowedBy()),
     * the latest session's first.
     *
     * @return list<WellnessCheckIn>
     */
    public function findForCoach(User $coach, User $athlete): array
    {
        /* @var list<WellnessCheckIn> */
        return CoachAthleteRepository::whereSessionFollowedBy($this->forAthlete($athlete), $coach)->getQuery()->getResult();
    }

    private function forAthlete(User $athlete): QueryBuilder
    {
        $qb = $this->createQueryBuilder('c')
            ->addSelect('s')
            ->join('c.session', 's')
            ->orderBy('s.startedAt', \SortDirection::Descending)
            ->addOrderBy('s.id', \SortDirection::Descending);

        return WorkoutSessionRepository::whereAthlete($qb, 's', $athlete)->addSelect('d', 'w', 'p');
    }
}
