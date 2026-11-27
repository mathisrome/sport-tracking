<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ProgramExercise;
use App\Exercise\ExerciseUsageChecker;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ProgramExercise>
 */
class ProgramExerciseRepository extends ServiceEntityRepository implements ExerciseUsageChecker
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProgramExercise::class);
    }

    /**
     * A library exercise prescribed in any program, archived ones included, cannot be deleted (C5).
     */
    public function findUsedExerciseIds(array $exercises): array
    {
        /** @var list<int> */
        return $this->createQueryBuilder('pe')
            ->select('DISTINCT IDENTITY(pe.exercise)')
            ->where('pe.exercise IN (:exercises)')
            ->setParameter('exercises', $exercises)
            ->getQuery()
            ->getSingleColumnResult();
    }
}
