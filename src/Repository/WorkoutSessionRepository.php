<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ProgramDay;
use App\Entity\ProgramWeek;
use App\Entity\User;
use App\Entity\WellnessCheckIn;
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
            ->orderBy('s.startedAt', \SortDirection::Descending)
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
            ->orderBy('s.finishedAt', \SortDirection::Descending)
            ->addOrderBy('s.id', \SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * The athlete's sessions, the latest first, with a given status or all of them, of one program (its id)
     * or of all of theirs.
     *
     * @return list<WorkoutSession>
     */
    public function findForAthlete(User $athlete, ?WorkoutSessionStatus $status = null, ?int $program = null): array
    {
        $qb = $this->forAthlete($athlete)
            ->addSelect('d', 'w', 'p')
            ->orderBy('s.startedAt', \SortDirection::Descending)
            ->addOrderBy('s.id', \SortDirection::Descending);

        if ($status instanceof WorkoutSessionStatus) {
            $qb->andWhere('s.status = :status')->setParameter('status', $status);
        }
        if (null !== $program) {
            $qb->andWhere('p.id = :program')->setParameter('program', $program);
        }

        /* @var list<WorkoutSession> */
        return $qb->getQuery()->getResult();
    }

    /**
     * The athlete's sessions their coach may read (CoachAthleteRepository::whereSessionFollowedBy()), the
     * latest first, with a given status or all of them.
     *
     * @return list<WorkoutSession>
     */
    public function findForCoach(User $coach, User $athlete, ?WorkoutSessionStatus $status = null): array
    {
        $qb = CoachAthleteRepository::whereSessionFollowedBy($this->forAthlete($athlete), $coach)
            ->addSelect('d', 'w', 'p')
            ->orderBy('s.startedAt', \SortDirection::Descending)
            ->addOrderBy('s.id', \SortDirection::Descending);

        if ($status instanceof WorkoutSessionStatus) {
            $qb->andWhere('s.status = :status')->setParameter('status', $status);
        }

        /* @var list<WorkoutSession> */
        return $qb->getQuery()->getResult();
    }

    /**
     * The ids of $week's days completed in calendar week $programWeekNumber of the program (it differs
     * from the week's own number when the week is replayed), in sessions launched since $since if given.
     *
     * @return list<int>
     */
    public function findCompletedDayIds(ProgramWeek $week, int $programWeekNumber, ?\DateTimeImmutable $since = null): array
    {
        $qb = $this->createQueryBuilder('s')
            ->select('DISTINCT d.id')
            ->join('s.programDay', 'd')
            ->where('d.week = :week')
            ->andWhere('s.programWeekNumber = :number')
            ->andWhere('s.status = :completed')
            ->setParameter('week', $week)
            ->setParameter('number', $programWeekNumber)
            ->setParameter('completed', WorkoutSessionStatus::Completed);
        if ($since instanceof \DateTimeImmutable) {
            $qb->andWhere('s.startedAt >= :since')->setParameter('since', $since);
        }

        /* @var list<int> */
        return $qb->getQuery()->getSingleColumnResult();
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
     * the program's), joining their day as "d", its week as "w" and its program as "p". SessionExerciseRepository
     * uses it too; completedByAthletesOf() follows the same path for all of a coach's athletes.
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
     * Whether the athlete said something about their body: a check-in, a note on a session or an
     * exercise, or a coach's comment, which may answer one.
     */
    public function hasHealthData(User $athlete): bool
    {
        $qb = $this->createQueryBuilder('s')
            ->select('1')
            ->leftJoin('s.exercises', 'e')
            ->leftJoin(WellnessCheckIn::class, 'c', 'ON', 'c.session = s')
            ->andWhere('c.id IS NOT NULL OR s.athleteNote IS NOT NULL OR e.athleteNote IS NOT NULL OR s.coachComment IS NOT NULL')
            ->setMaxResults(1);

        return [] !== self::whereAthlete($qb, 's', $athlete)->getQuery()->getScalarResult();
    }

    /**
     * The latest completed sessions the coach may read, of all their athletes together, the last ended first.
     *
     * @return list<WorkoutSession>
     */
    public function findLatestCompletedOfAthletesOf(User $coach, int $limit): array
    {
        /* @var list<WorkoutSession> */
        return $this->completedByAthletesOf($coach)
            ->addSelect('d', 'w', 'p', 'a')
            ->join('p.athlete', 'a')
            ->orderBy('s.finishedAt', \SortDirection::Descending)
            ->addOrderBy('s.id', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * When each of the coach's athletes ended their last completed session the coach may read, by athlete id
     * (an athlete without any is left out).
     *
     * @return array<int, \DateTimeImmutable>
     */
    public function findLastCompletedAtByAthleteOf(User $coach): array
    {
        /** @var list<array{athlete: int, lastAt: string}> $rows */
        $rows = $this->completedByAthletesOf($coach)
            ->select('IDENTITY(p.athlete) AS athlete', 'MAX(s.finishedAt) AS lastAt')
            ->groupBy('p.athlete')
            ->getQuery()
            ->getScalarResult();

        return array_map(
            static fn (string $lastAt): \DateTimeImmutable => new \DateTimeImmutable($lastAt),
            array_column($rows, 'lastAt', 'athlete'),
        );
    }

    /**
     * The completed sessions the coach may read (CoachAthleteRepository::whereSessionFollowedBy()), their day as "d", its week as "w" and its
     * program as "p".
     */
    private function completedByAthletesOf(User $coach): QueryBuilder
    {
        $qb = $this->createQueryBuilder('s')
            ->join('s.programDay', 'd')
            ->join('d.week', 'w')
            ->join('w.program', 'p')
            ->where('s.status = :completed')
            ->setParameter('completed', WorkoutSessionStatus::Completed);

        return CoachAthleteRepository::whereSessionFollowedBy($qb, $coach);
    }

    /**
     * The sessions of an athlete.
     */
    private function forAthlete(User $athlete): QueryBuilder
    {
        return self::whereAthlete($this->createQueryBuilder('s'), 's', $athlete);
    }
}
