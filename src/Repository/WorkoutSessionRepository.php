<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ProgramDay;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\WorkoutSessionStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<WorkoutSession>
 */
class WorkoutSessionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WorkoutSession::class);
    }

    /**
     * The athlete's session in progress (paused or on screen), the latest if there were several.
     */
    public function findInProgressFor(User $athlete): ?WorkoutSession
    {
        /* @var ?WorkoutSession */
        return $this->forAthlete($athlete)
            ->andWhere('s.status = :status')
            ->setParameter('status', WorkoutSessionStatus::InProgress)
            ->orderBy('s.startedAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * The athlete's sessions, the latest first, with a given status or all of them.
     *
     * @return list<WorkoutSession>
     */
    public function findForAthlete(User $athlete, ?WorkoutSessionStatus $status = null): array
    {
        $qb = $this->forAthlete($athlete)
            ->addSelect('d', 'w', 'p')
            ->orderBy('s.startedAt', 'DESC')
            ->addOrderBy('s.id', 'DESC');

        if ($status instanceof WorkoutSessionStatus) {
            $qb->andWhere('s.status = :status')->setParameter('status', $status);
        }

        /* @var list<WorkoutSession> */
        return $qb->getQuery()->getResult();
    }

    /**
     * Whether the day was ever played: it then cannot be removed from the editor.
     */
    public function existsForDay(ProgramDay $day): bool
    {
        return null !== $this->findOneBy(['programDay' => $day]);
    }

    /**
     * The sessions of an athlete (MCD §4.2: no athlete column, the athlete is the program's).
     */
    private function forAthlete(User $athlete): QueryBuilder
    {
        return $this->createQueryBuilder('s')
            ->join('s.programDay', 'd')
            ->join('d.week', 'w')
            ->join('w.program', 'p')
            ->where('p.athlete = :athlete')
            ->setParameter('athlete', $athlete);
    }
}
