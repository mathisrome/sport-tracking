<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\AthleteFilter;
use App\Entity\CoachAthlete;
use App\Entity\User;
use App\Enum\AthleteSort;
use App\Enum\CoachAthleteStatus;
use App\Util\LikePattern;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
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
     * The invitation behind a link (§6.1), while it can still be accepted (neither answered nor expired),
     * with its coach (shown on every invitation page).
     */
    public function findPendingByToken(string $token): ?CoachAthlete
    {
        /* @var ?CoachAthlete */
        return $this->createQueryBuilder('ca')
            ->addSelect('c')
            ->join('ca.coach', 'c')
            ->where('ca.token = :token')
            ->andWhere('ca.status = :pending AND ca.invitedAt > :expiredBefore')
            ->setParameter('token', $token)
            ->setParameter('pending', CoachAthleteStatus::Pending)
            ->setParameter('expiredBefore', self::expiredBefore(), Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * C6 · the coach's athletes matching $filter (search in the email and the names), by name unless
     * $filter sorts them otherwise.
     *
     * @return list<CoachAthlete>
     */
    public function findActiveForCoach(User $coach, AthleteFilter $filter = new AthleteFilter()): array
    {
        $qb = $this->createQueryBuilder('ca')
            ->addSelect('a')
            ->join('ca.athlete', 'a')
            ->where('ca.coach = :coach')
            ->andWhere('ca.status = :active')
            ->setParameter('coach', $coach)
            ->setParameter('active', CoachAthleteStatus::Active);

        if (null !== $search = $filter->search()) {
            $qb->andWhere('LOWER(a.email) LIKE :search OR LOWER(a.firstName) LIKE :search OR LOWER(a.lastName) LIKE :search')
                ->setParameter('search', LikePattern::contains($search));
        }

        $direction = $filter->direction->forQuery();
        match ($filter->sort) {
            AthleteSort::Name => $qb->orderBy('a.lastName', $direction)->addOrderBy('a.firstName', $direction),
            AthleteSort::Email => $qb->orderBy('a.email', $direction),
            AthleteSort::Since => $qb->orderBy('ca.acceptedAt', $direction),
        };

        /* @var list<CoachAthlete> */
        return $qb
            ->addOrderBy('a.lastName')
            ->addOrderBy('a.firstName')
            ->addOrderBy('a.email')
            ->getQuery()
            ->getResult();
    }

    /**
     * C6 · the coach's invitations without an answer, expired ones included, newest first.
     *
     * @return list<CoachAthlete>
     */
    public function findPendingForCoach(User $coach): array
    {
        return $this->findBy(['coach' => $coach, 'status' => CoachAthleteStatus::Pending], ['invitedAt' => 'DESC', 'id' => 'DESC']);
    }

    /**
     * The coach's open link with this email, case-insensitively: an athlete whose account has this
     * email, or an invitation sent to it that can still be accepted.
     */
    public function findOpenForCoachAndEmail(User $coach, string $email): ?CoachAthlete
    {
        /* @var ?CoachAthlete */
        return $this->createQueryBuilder('ca')
            ->leftJoin('ca.athlete', 'a')
            ->where('ca.coach = :coach')
            ->andWhere('(ca.status = :active AND LOWER(a.email) = :email) OR (ca.status = :pending AND ca.invitedAt > :expiredBefore AND LOWER(ca.invitedEmail) = :email)')
            ->setParameter('coach', $coach)
            ->setParameter('active', CoachAthleteStatus::Active)
            ->setParameter('pending', CoachAthleteStatus::Pending)
            ->setParameter('expiredBefore', self::expiredBefore(), Types::DATETIME_IMMUTABLE)
            ->setParameter('email', mb_strtolower($email))
            // "active" sorts before "pending": an athlete already coached wins over a stale invitation.
            ->orderBy('ca.status')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * The coach's expired invitations to this email, case-insensitively.
     *
     * @return list<CoachAthlete>
     */
    public function findExpiredForCoachAndEmail(User $coach, string $email): array
    {
        /* @var list<CoachAthlete> */
        return $this->createQueryBuilder('ca')
            ->where('ca.coach = :coach')
            ->andWhere('ca.status = :pending AND ca.invitedAt <= :expiredBefore')
            ->andWhere('LOWER(ca.invitedEmail) = :email')
            ->setParameter('coach', $coach)
            ->setParameter('pending', CoachAthleteStatus::Pending)
            ->setParameter('expiredBefore', self::expiredBefore(), Types::DATETIME_IMMUTABLE)
            ->setParameter('email', mb_strtolower($email))
            ->getQuery()
            ->getResult();
    }

    /**
     * Keeps the rows of $qb whose $athlete (a path to a user, "p.athlete") is one of $coach's active
     * athletes: a former one or a pending invitation gives nothing. Their sessions follow
     * a narrower rule: whereSessionFollowedBy().
     */
    public static function whereActiveAthleteOf(QueryBuilder $qb, string $athlete, User $coach): QueryBuilder
    {
        return $qb
            ->andWhere(\sprintf('%s IN (SELECT IDENTITY(link.athlete) FROM %s link WHERE link.coach = :linkCoach AND link.status = :linkActive)', $athlete, CoachAthlete::class))
            ->setParameter('linkCoach', $coach)
            ->setParameter('linkActive', CoachAthleteStatus::Active);
    }

    /**
     * Keeps the sessions of $qb, aliased "s" with their program as "p", that $coach may read: the rule of
     * CoachAthlete::covers(), for a query.
     */
    public static function whereSessionFollowedBy(QueryBuilder $qb, User $coach): QueryBuilder
    {
        return $qb
            ->andWhere('p.author = :linkCoach')
            ->andWhere(\sprintf('EXISTS (SELECT 1 FROM %s link WHERE link.coach = :linkCoach AND link.athlete = p.athlete AND link.status = :linkActive AND link.acceptedAt <= s.startedAt)', CoachAthlete::class))
            ->setParameter('linkCoach', $coach)
            ->setParameter('linkActive', CoachAthleteStatus::Active);
    }

    /** An invitation sent at this moment or before has expired (CoachAthlete::isExpired()). */
    private static function expiredBefore(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(\sprintf('-%d days', CoachAthlete::INVITATION_DAYS));
    }
}
