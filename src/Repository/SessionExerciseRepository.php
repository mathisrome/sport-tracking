<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\SessionExercise;
use App\Service\ExerciseUsageChecker;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SessionExercise>
 */
class SessionExerciseRepository extends ServiceEntityRepository implements ExerciseUsageChecker
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SessionExercise::class);
    }

    /**
     * A library exercise played in any session cannot be deleted (C5): the history refers to it.
     */
    public function findUsedExerciseIds(array $exercises): array
    {
        /* @var list<int> */
        return $this->createQueryBuilder('se')
            ->select('DISTINCT IDENTITY(se.exercise)')
            ->where('se.exercise IN (:exercises)')
            ->setParameter('exercises', $exercises)
            ->getQuery()
            ->getSingleColumnResult();
    }
}
