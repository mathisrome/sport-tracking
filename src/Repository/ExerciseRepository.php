<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Exercise;
use App\Entity\User;
use App\Enum\ExerciseScope;
use App\Enum\Locale;
use App\Exercise\ExerciseFilter;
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
     * The library of $owner (global exercises + their own; null = the global library alone, where
     * the scope filter does not apply), filtered and sorted by name in $locale (with fallback).
     *
     * @return list<Exercise>
     */
    public function findForLibrary(?User $owner, ExerciseFilter $filter, Locale $locale): array
    {
        $qb = $this->createQueryBuilder('e');

        if (null === $owner || ExerciseScope::Global === $filter->scope) {
            $qb->andWhere('e.owner IS NULL');
        } elseif (ExerciseScope::Private === $filter->scope) {
            $qb->andWhere('e.owner = :owner')->setParameter('owner', $owner);
        } else {
            $qb->andWhere('e.owner IS NULL OR e.owner = :owner')->setParameter('owner', $owner);
        }

        if (null !== $filter->muscle) {
            $qb->andWhere('e.primaryMuscle = :muscle')->setParameter('muscle', $filter->muscle);
        }

        if (null !== $search = $filter->search()) {
            $qb->andWhere('LOWER(e.nameFr) LIKE :search OR LOWER(e.nameEn) LIKE :search')
                ->setParameter('search', '%'.addcslashes(mb_strtolower($search), '%_\\').'%');
        }

        $sortName = Locale::En === $locale ? 'COALESCE(e.nameEn, e.nameFr)' : 'COALESCE(e.nameFr, e.nameEn)';

        /** @var list<Exercise> */
        return $qb
            ->addSelect($sortName.' AS HIDDEN sortName')
            ->orderBy('sortName')
            ->addOrderBy('e.id')
            ->getQuery()
            ->getResult();
    }
}
