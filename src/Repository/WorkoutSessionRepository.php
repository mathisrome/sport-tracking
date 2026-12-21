<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ProgramDay;
use App\Entity\ProgramWeek;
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
     * The athlete's completed session that ended last.
     */
    public function findLastCompletedFor(User $athlete): ?WorkoutSession
    {
        /* @var ?WorkoutSession */
        return $this->forAthlete($athlete)
            ->addSelect('d')
            ->andWhere('s.status = :status')
            ->setParameter('status', WorkoutSessionStatus::Completed)
            ->orderBy('s.finishedAt', 'DESC')
            ->addOrderBy('s.id', 'DESC')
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
     * The ids of $week's days completed in calendar week $programWeekNumber of the program (it differs
     * from the week's own number when the week is replayed).
     *
     * @return list<int>
     */
    public function findCompletedDayIds(ProgramWeek $week, int $programWeekNumber): array
    {
        /* @var list<int> */
        return $this->createQueryBuilder('s')
            ->select('DISTINCT d.id')
            ->join('s.programDay', 'd')
            ->where('d.week = :week')
            ->andWhere('s.programWeekNumber = :number')
            ->andWhere('s.status = :completed')
            ->setParameter('week', $week)
            ->setParameter('number', $programWeekNumber)
            ->setParameter('completed', WorkoutSessionStatus::Completed)
            ->getQuery()
            ->getSingleColumnResult();
    }

    /**
     * Whether the day was ever played: it then cannot be removed from the editor.
     */
    public function existsForDay(ProgramDay $day): bool
    {
        return null !== $this->findOneBy(['programDay' => $day]);
    }

    /**
     * Keeps $athlete's sessions, aliased $session in $qb (MCD §4.2: no athlete column, the athlete is
     * the program's), joining their day as "d", its week as "w" and its program as "p". The one place
     * this rule is written: SessionExerciseRepository uses it too.
     */
    public static function whereAthlete(QueryBuilder $qb, string $session, User $athlete): QueryBuilder
    {
        return $qb
            ->join($session.'.programDay', 'd')
            ->join('d.week', 'w')
            ->join('w.program', 'p')
            ->andWhere('p.athlete = :athlete')
            ->setParameter('athlete', $athlete);
    }

    /**
     * The sessions of an athlete.
     */
    private function forAthlete(User $athlete): QueryBuilder
    {
        return self::whereAthlete($this->createQueryBuilder('s'), 's', $athlete);
    }
}
