<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\ProgramFilter;
use App\Entity\Program;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\ProgramSort;
use App\Enum\ProgramStatus;
use App\Util\LikePattern;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Program>
 */
class ProgramRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Program::class);
    }

    /**
     * The programs this user wrote, archived ("deleted") ones included: the athlete's quota (§3).
     */
    public function countAuthoredBy(User $author): int
    {
        return $this->count(['author' => $author]);
    }

    /**
     * The athlete's active program: at most one (Program::UNIQUE_ACTIVE_ATHLETE).
     */
    public function findActiveFor(User $athlete): ?Program
    {
        return $this->findOneBy(['athlete' => $athlete, 'status' => ProgramStatus::Active]);
    }

    /**
     * The programs the athlete played at least one session of, the latest started first: the history's filter (A6).
     *
     * @return list<Program>
     */
    public function findPlayedBy(User $athlete): array
    {
        /* @var list<Program> */
        return $this->createQueryBuilder('p')
            ->where('p.athlete = :athlete')
            ->andWhere(\sprintf('EXISTS (SELECT 1 FROM %s s JOIN s.programDay d JOIN d.week w WHERE w.program = p)', WorkoutSession::class))
            ->setParameter('athlete', $athlete)
            ->orderBy('p.startDate', \SortDirection::Descending)
            ->addOrderBy('p.id', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /**
     * The active program of each of the coach's active athletes, by athlete id, with its weeks and days.
     *
     * @return array<int, Program>
     */
    public function findActiveByAthleteOf(User $coach): array
    {
        $qb = $this->createQueryBuilder('p')
            ->addSelect('w', 'd')
            ->leftJoin('p.weeks', 'w')
            ->leftJoin('w.days', 'd')
            ->where('p.status = :status')
            ->setParameter('status', ProgramStatus::Active);

        /** @var list<Program> $programs */
        $programs = CoachAthleteRepository::whereActiveAthleteOf($qb, 'p.athlete', $coach)->getQuery()->getResult();

        $byAthlete = [];
        foreach ($programs as $program) {
            $byAthlete[(int) $program->getAthlete()->getId()] = $program;
        }

        return $byAthlete;
    }

    /**
     * The programs the user follows or wrote (for their athletes) matching $filter (search in the
     * name), archived last, then sorted as $filter says. With $athlete, the programs that athlete
     * follows instead, whoever wrote them (a coach's view of one athlete).
     *
     * @return list<Program>
     */
    public function findForUser(User $user, ProgramFilter $filter, ?User $athlete = null): array
    {
        $qb = $this->createQueryBuilder('p')
            ->addSelect('athlete', 'author')
            ->join('p.athlete', 'athlete')
            ->leftJoin('p.author', 'author');

        if ($athlete instanceof User) {
            $qb->where('p.athlete = :athlete')->setParameter('athlete', $athlete);
        } else {
            $qb->where('p.athlete = :user OR p.author = :user')->setParameter('user', $user);
        }

        if ($filter->status instanceof ProgramStatus) {
            $qb->andWhere('p.status = :status')->setParameter('status', $filter->status);
        }

        if (null !== $search = $filter->search()) {
            $qb->andWhere('LOWER(p.name) LIKE :search')->setParameter('search', LikePattern::contains($search));
        }

        $qb->addSelect("CASE WHEN p.status = 'archived' THEN 1 ELSE 0 END AS HIDDEN archived")->orderBy('archived');
        $direction = $filter->direction->forQuery();
        match ($filter->sort) {
            ProgramSort::Name => $qb->addOrderBy('p.name', $direction),
            // By surname, as the coach's athletes.
            ProgramSort::Athlete => $qb->addOrderBy('athlete.lastName', $direction)->addOrderBy('athlete.firstName', $direction),
            ProgramSort::StartDate => $qb->addOrderBy('p.startDate', $direction),
        };

        /* @var list<Program> */
        return $qb
            ->addOrderBy('p.createdAt', \SortDirection::Descending)
            ->addOrderBy('p.id', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }
}
