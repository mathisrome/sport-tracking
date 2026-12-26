<?php

namespace App\Repository;

use App\Dto\UserFilter;
use App\Entity\CoachAthlete;
use App\Entity\User;
use App\Enum\CoachAthleteStatus;
use App\Enum\Role;
use App\Enum\UserSort;
use App\Enum\UserStatus;
use App\Util\LikePattern;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * Used to upgrade (rehash) the user's password automatically over time.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

    /**
     * The account a person means by this email, whatever its capitals (a phone may add one). Emails are unique with
     * their capitals: the exact one comes first.
     */
    public function findOneByEmailIgnoringCase(string $email): ?User
    {
        $users = $this->createQueryBuilder('u')
            ->andWhere('LOWER(u.email) = :email')
            ->setParameter('email', mb_strtolower($email))
            ->orderBy('u.id')
            ->getQuery()
            ->getResult();

        return array_find($users, static fn (User $user): bool => $user->getEmail() === $email) ?? $users[0] ?? null;
    }

    /**
     * The admin's user list (§6.4): accounts matching $filter (search in the email and the names),
     * sorted as $filter says, then by email.
     *
     * The role is filtered in PHP: User::$roles is a JSON column, which DQL cannot search, and the
     * list stays small (one account per person on the platform).
     *
     * @return list<User>
     */
    public function findForAdmin(UserFilter $filter): array
    {
        $qb = $this->createQueryBuilder('u');

        if ($filter->status instanceof UserStatus) {
            $qb->andWhere('u.active = :active')->setParameter('active', UserStatus::Active === $filter->status);
        }

        if (null !== $search = $filter->search()) {
            $qb->andWhere('LOWER(u.email) LIKE :search OR LOWER(u.firstName) LIKE :search OR LOWER(u.lastName) LIKE :search')
                ->setParameter('search', LikePattern::contains($search));
        }

        $direction = $filter->direction->forQuery();
        match ($filter->sort) {
            // By surname, as the coach's athletes.
            UserSort::Name => $qb->orderBy('u.lastName', $direction)->addOrderBy('u.firstName', $direction),
            UserSort::Email => $qb->orderBy('u.email', $direction),
            // Active first in ascending order.
            UserSort::Status => $qb->orderBy('u.active', $filter->direction->opposite()->forQuery()),
        };

        /** @var list<User> $users */
        $users = $qb->addOrderBy('u.email')->getQuery()->getResult();

        if (!$filter->role instanceof Role) {
            return $users;
        }

        return array_values(array_filter(
            $users,
            static fn (User $user): bool => \in_array($filter->role->value, $user->getRoles(), true),
        ));
    }

    /**
     * The active admins other than $user: the platform must keep one able to log in (§6.4). The role is
     * filtered in PHP (JSON column, see findForAdmin()).
     */
    public function countActiveAdminsOtherThan(User $user): int
    {
        return \count(array_filter(
            $this->findBy(['active' => true]),
            static fn (User $admin): bool => $admin->getId() !== $user->getId() && Role::Admin === $admin->getRole(),
        ));
    }

    /**
     * The accounts unused since $limit that may be deleted for it (App\Service\InactiveAccounts). Left out:
     * - admins (filtered in PHP: JSON column, see findForAdmin());
     * - coaches who still have an athlete;
     * - deactivated accounts, whose owner could not log in to keep them.
     *
     * @return list<User>
     */
    public function findInactiveSince(\DateTimeImmutable $limit): array
    {
        /** @var list<User> $users */
        $users = $this->createQueryBuilder('u')
            ->where('u.active = true')
            ->andWhere('u.lastActiveAt <= :limit')
            ->andWhere(\sprintf('NOT EXISTS (SELECT link.id FROM %s link WHERE link.coach = u AND link.status = :linkActive)', CoachAthlete::class))
            ->setParameter('limit', $limit)
            ->setParameter('linkActive', CoachAthleteStatus::Active)
            ->orderBy('u.id')
            ->getQuery()
            ->getResult();

        return array_values(array_filter($users, static fn (User $user): bool => Role::Admin !== $user->getRole()));
    }
}
