<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ProgramExercise;
use App\Entity\User;
use App\Service\ExerciseUsageChecker;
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
        /* @var list<int> */
        return $this->createQueryBuilder('pe')
            ->select('DISTINCT IDENTITY(pe.exercise)')
            ->where('pe.exercise IN (:exercises)')
            ->setParameter('exercises', $exercises)
            ->getQuery()
            ->getSingleColumnResult();
    }

    /**
     * Where $owner's private exercises are prescribed in another athlete's program (one a coach wrote
     * for them): the rows AccountEraser hands over to that athlete before deleting the account.
     *
     * @return list<array<string, mixed>> the row "id", its "exercise" id and the program's "athlete" id
     */
    public function findUsesOfPrivateExercisesByOthers(User $owner): array
    {
        return $this->createQueryBuilder('pe')
            ->select('pe.id AS id', 'IDENTITY(pe.exercise) AS exercise', 'IDENTITY(p.athlete) AS athlete')
            ->join('pe.exercise', 'e')
            ->join('pe.day', 'd')
            ->join('d.week', 'w')
            ->join('w.program', 'p')
            ->where('e.owner = :owner')
            ->andWhere('p.athlete <> :owner')
            ->setParameter('owner', $owner)
            ->getQuery()
            ->getArrayResult();
    }
}
