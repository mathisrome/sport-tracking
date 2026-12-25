<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\RestTimer;
use App\Entity\User;
use App\Entity\WorkoutSession;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<RestTimer>
 */
class RestTimerRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RestTimer::class);
    }

    /**
     * The session's running rest (its end may be past, when the worker is late), as it is in the database
     * now: the worker or another request may have changed it since it was read.
     */
    public function findRunning(WorkoutSession $session): ?RestTimer
    {
        /* @var ?RestTimer */
        return $this->createQueryBuilder('r')
            ->where('r.runningSession = :session')
            ->setParameter('session', $session)
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();
    }

    /**
     * The session's latest rest, running or not.
     */
    public function findLast(WorkoutSession $session): ?RestTimer
    {
        return $this->findOneBy(['session' => $session], ['id' => 'DESC']);
    }

    /**
     * The athlete's rests, in the order they were taken.
     *
     * @return list<RestTimer>
     */
    public function findForAthlete(User $athlete): array
    {
        $qb = $this->createQueryBuilder('r')
            ->addSelect('s')
            ->join('r.session', 's')
            ->orderBy('r.startedAt', \SortDirection::Ascending)
            ->addOrderBy('r.id', \SortDirection::Ascending);

        /* @var list<RestTimer> */
        return WorkoutSessionRepository::whereAthlete($qb, 's', $athlete)->addSelect('d', 'w', 'p')->getQuery()->getResult();
    }
}
