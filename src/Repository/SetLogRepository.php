<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Exercise;
use App\Entity\SetLog;
use App\Entity\WorkoutSession;
use App\Enum\SetType;
use App\Enum\WeightUnit;
use App\Enum\WorkoutSessionStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SetLog>
 */
class SetLogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SetLog::class);
    }

    /**
     * The heaviest numeric work-set load of each of $exercises in the completed sessions of $session's
     * athlete launched before it (the bar a record of $session has to beat), by exercise id and unit:
     * loads are stored as typed (MCD §4.3), the caller converts them to compare.
     *
     * @param list<Exercise> $exercises
     *
     * @return list<array{exercise: int|string, unit: WeightUnit|string, best: numeric-string}>
     */
    public function findBestLoadsBefore(WorkoutSession $session, array $exercises): array
    {
        if ([] === $exercises) {
            return [];
        }

        /* @var list<array{exercise: int|string, unit: WeightUnit|string, best: numeric-string}> */
        return array_values(WorkoutSessionRepository::whereAthlete(
            $this->createQueryBuilder('l')->join('l.sessionExercise', 'se')->join('se.session', 's'),
            's',
            $session->getAthlete(),
        )
            ->select('IDENTITY(se.exercise) AS exercise', 'l.loadUnit AS unit', 'MAX(l.load) AS best')
            ->andWhere('se.exercise IN (:exercises)')
            ->andWhere('s.status = :completed')
            ->andWhere('s.startedAt < :startedAt')
            ->andWhere('s <> :session')
            ->andWhere('l.type = :work')
            ->andWhere('l.load IS NOT NULL')
            ->setParameter('exercises', $exercises)
            ->setParameter('completed', WorkoutSessionStatus::Completed)
            ->setParameter('startedAt', $session->getStartedAt())
            ->setParameter('session', $session)
            ->setParameter('work', SetType::Work)
            ->groupBy('se.exercise', 'l.loadUnit')
            ->getQuery()
            ->getArrayResult());
    }
}
