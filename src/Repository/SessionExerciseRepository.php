<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\SessionExercise;
use App\Entity\SetLog;
use App\Entity\User;
use App\Enum\SetType;
use App\Enum\WorkoutSessionStatus;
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

    /**
     * The latest occurrence of $current's library exercise, with work sets logged, in a completed
     * session of the same athlete launched before $current's (§5.8 "semaine précédente"): $current's may
     * be over, on the coach's review. The id settles two launches in the same second. With $sameSlot,
     * only in the same program, on the same day (its position in the week) and at the same letter: a Top Set and a
     * Back Off Set of one exercise in a day each find their own. Without, in any program and day; the
     * first letter of the latest session then. A $viewer other than the athlete is their coach: only among
     * the sessions they may read.
     */
    public function findPreviousOccurrence(SessionExercise $current, bool $sameSlot, User $viewer): ?SessionExercise
    {
        $session = $current->getSession();
        $athlete = $session->getAthlete();
        $qb = WorkoutSessionRepository::whereAthlete($this->createQueryBuilder('se')->join('se.session', 's'), 's', $athlete)
            ->andWhere('se.exercise = :exercise')
            ->andWhere('s.status = :completed')
            ->andWhere('s.startedAt < :startedAt OR (s.startedAt = :startedAt AND s.id < :session)')
            ->andWhere(\sprintf('EXISTS (SELECT 1 FROM %s l WHERE l.sessionExercise = se AND l.type = :work)', SetLog::class))
            ->setParameter('exercise', $current->getExercise())
            ->setParameter('completed', WorkoutSessionStatus::Completed)
            ->setParameter('startedAt', $session->getStartedAt())
            ->setParameter('session', $session->getId())
            ->setParameter('work', SetType::Work)
            ->orderBy('s.finishedAt', \SortDirection::Descending)
            ->addOrderBy('s.id', \SortDirection::Descending)
            ->addOrderBy('se.position', \SortDirection::Ascending)
            ->setMaxResults(1);
        if ($viewer !== $athlete) {
            CoachAthleteRepository::whereSessionFollowedBy($qb, $viewer);
        }
        if ($sameSlot) {
            $qb->andWhere('p = :program')
                ->andWhere('d.position = :day')
                ->andWhere('se.position = :position')
                ->setParameter('program', $session->getProgram())
                ->setParameter('day', $session->getProgramDay()->getPosition())
                ->setParameter('position', $current->getPosition());
        }

        /* @var ?SessionExercise */
        return $qb->getQuery()->getOneOrNullResult();
    }

    /**
     * Where $owner's private exercises were played in another athlete's session: the rows
     * AccountEraser hands over to that athlete before deleting the account.
     *
     * @return list<array<string, mixed>> the row "id", its "exercise" id and the program's "athlete" id
     */
    public function findUsesOfPrivateExercisesByOthers(User $owner): array
    {
        return $this->createQueryBuilder('se')
            ->select('se.id AS id', 'IDENTITY(se.exercise) AS exercise', 'IDENTITY(p.athlete) AS athlete')
            ->join('se.exercise', 'e')
            ->join('se.session', 's')
            ->join('s.programDay', 'd')
            ->join('d.week', 'w')
            ->join('w.program', 'p')
            ->where('e.owner = :owner')
            ->andWhere('p.athlete <> :owner')
            ->setParameter('owner', $owner)
            ->getQuery()
            ->getArrayResult();
    }
}
