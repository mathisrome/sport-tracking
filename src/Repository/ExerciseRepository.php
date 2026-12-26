<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\ExerciseFilter;
use App\Entity\Exercise;
use App\Entity\SessionExercise;
use App\Entity\SetLog;
use App\Entity\User;
use App\Enum\ExerciseScope;
use App\Enum\ExerciseSort;
use App\Enum\Locale;
use App\Enum\Muscle;
use App\Enum\SetType;
use App\Enum\WorkoutSessionStatus;
use App\Util\LikePattern;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Exercise>
 */
class ExerciseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Exercise::class);
    }

    /**
     * The exercises $owner sees in their library (global ones + their own; null = the global ones alone, where
     * the scope filter does not apply), filtered and sorted as $filter says; names are read in $locale
     * (with fallback).
     *
     * @return list<Exercise>
     */
    public function findVisibleTo(?User $owner, ExerciseFilter $filter, Locale $locale): array
    {
        $qb = $this->createQueryBuilder('e');

        if (!$owner instanceof User || ExerciseScope::Global === $filter->scope) {
            $qb->andWhere('e.owner IS NULL');
        } elseif (ExerciseScope::Private === $filter->scope) {
            $qb->andWhere('e.owner = :owner')->setParameter('owner', $owner);
        } else {
            $qb->andWhere('e.owner IS NULL OR e.owner = :owner')->setParameter('owner', $owner);
        }

        if ($filter->muscle instanceof Muscle) {
            $qb->andWhere('e.primaryMuscle = :muscle')->setParameter('muscle', $filter->muscle);
        }

        if (null !== $search = $filter->search()) {
            $qb->andWhere('LOWER(e.nameFr) LIKE :search OR LOWER(e.nameEn) LIKE :search')
                ->setParameter('search', LikePattern::contains($search));
        }

        $sortName = Locale::En === $locale ? 'COALESCE(e.nameEn, e.nameFr)' : 'COALESCE(e.nameFr, e.nameEn)';
        $qb->addSelect($sortName.' AS HIDDEN sortName');
        $direction = $filter->direction->forQuery();

        match ($filter->sort) {
            ExerciseSort::Name => $qb->orderBy('sortName', $direction),
            ExerciseSort::PrimaryMuscle => $qb->orderBy('e.primaryMuscle', $direction)->addOrderBy('sortName'),
            // Global first in ascending order.
            ExerciseSort::Scope => $qb->addSelect('CASE WHEN e.owner IS NULL THEN 0 ELSE 1 END AS HIDDEN sortScope')
                ->orderBy('sortScope', $direction)->addOrderBy('sortName'),
        };

        /* @var list<Exercise> */
        return $qb
            ->addOrderBy('e.id')
            ->getQuery()
            ->getResult();
    }

    /**
     * The exercises $athlete logged work sets on in completed sessions, whoever owns them, the last one
     * done first. A $viewer other than the athlete is their coach: only from the sessions they may read.
     *
     * @return list<Exercise>
     */
    public function findCompletedBy(User $athlete, User $viewer): array
    {
        $qb = WorkoutSessionRepository::whereAthlete(
            $this->getEntityManager()->createQueryBuilder()->from(SessionExercise::class, 'se')->join('se.session', 's'),
            's',
            $athlete,
        )
            ->select('IDENTITY(se.exercise) AS exercise')
            ->addSelect('MAX(s.startedAt) AS HIDDEN lastAt')
            ->andWhere('s.status = :completed')
            ->andWhere(\sprintf('EXISTS (SELECT 1 FROM %s l WHERE l.sessionExercise = se AND l.type = :work)', SetLog::class))
            ->setParameter('completed', WorkoutSessionStatus::Completed)
            ->setParameter('work', SetType::Work)
            ->groupBy('se.exercise')
            ->orderBy('lastAt', \SortDirection::Descending)
            ->addOrderBy('exercise');
        if ($viewer !== $athlete) {
            CoachAthleteRepository::whereSessionFollowedBy($qb, $viewer);
        }
        /** @var list<int|string> $ids */
        $ids = $qb->getQuery()->getSingleColumnResult();

        $rank = array_flip(array_map(intval(...), $ids));
        $exercises = $this->findBy(['id' => array_keys($rank)]);
        usort($exercises, static fn (Exercise $a, Exercise $b): int => $rank[(int) $a->getId()] <=> $rank[(int) $b->getId()]);

        return $exercises;
    }
}
