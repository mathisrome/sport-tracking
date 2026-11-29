<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CoachAthlete;
use App\Entity\User;
use App\Enum\CoachAthleteStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CoachAthlete>
 */
class CoachAthleteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CoachAthlete::class);
    }

    /**
     * The athlete's current coaching link, if any (there is at most one, §3).
     */
    public function findActiveForAthlete(User $athlete): ?CoachAthlete
    {
        return $this->findOneBy(['athlete' => $athlete, 'status' => CoachAthleteStatus::Active]);
    }

    public function isActiveCoachOf(User $coach, User $athlete): bool
    {
        return $this->findActiveForAthlete($athlete)?->getCoach() === $coach;
    }

    /**
     * The invitation behind a link (§6.1), while it can still be accepted, with its coach (shown on
     * every invitation page).
     */
    public function findPendingByToken(string $token): ?CoachAthlete
    {
        /* @var ?CoachAthlete */
        return $this->createQueryBuilder('ca')
            ->addSelect('c')
            ->join('ca.coach', 'c')
            ->where('ca.token = :token')
            ->andWhere('ca.status = :pending')
            ->setParameter('token', $token)
            ->setParameter('pending', CoachAthleteStatus::Pending)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * C6 · the coach's athletes, by name.
     *
     * @return list<CoachAthlete>
     */
    public function findActiveForCoach(User $coach): array
    {
        /* @var list<CoachAthlete> */
        return $this->createQueryBuilder('ca')
            ->addSelect('a')
            ->join('ca.athlete', 'a')
            ->where('ca.coach = :coach')
            ->andWhere('ca.status = :active')
            ->setParameter('coach', $coach)
            ->setParameter('active', CoachAthleteStatus::Active)
            ->orderBy('a.lastName')
            ->addOrderBy('a.firstName')
            ->addOrderBy('a.email')
            ->getQuery()
            ->getResult();
    }

    /**
     * C6 · the coach's invitations waiting for an answer, newest first.
     *
     * @return list<CoachAthlete>
     */
    public function findPendingForCoach(User $coach): array
    {
        return $this->findBy(['coach' => $coach, 'status' => CoachAthleteStatus::Pending], ['invitedAt' => 'DESC', 'id' => 'DESC']);
    }

    /**
     * The coach's open link with this email, case-insensitively: an athlete whose account has this
     * email, or an invitation sent to it and not answered yet.
     */
    public function findOpenForCoachAndEmail(User $coach, string $email): ?CoachAthlete
    {
        /* @var ?CoachAthlete */
        return $this->createQueryBuilder('ca')
            ->leftJoin('ca.athlete', 'a')
            ->where('ca.coach = :coach')
            ->andWhere('(ca.status = :active AND LOWER(a.email) = :email) OR (ca.status = :pending AND LOWER(ca.invitedEmail) = :email)')
            ->setParameter('coach', $coach)
            ->setParameter('active', CoachAthleteStatus::Active)
            ->setParameter('pending', CoachAthleteStatus::Pending)
            ->setParameter('email', mb_strtolower($email))
            // "active" sorts before "pending": an athlete already coached wins over a stale invitation.
            ->orderBy('ca.status')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
