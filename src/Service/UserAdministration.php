<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\UserData;
use App\Dto\UserFilter;
use App\Dto\UserRow;
use App\Entity\User;
use App\Enum\UserStatus;
use App\Repository\UserRepository;
use App\Security\Voter\UserVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The admin's user management (§6.4): list, create with a role, deactivate / reactivate. Who may
 * change a status is decided by UserVoter.
 */
final readonly class UserAdministration
{
    public function __construct(
        private UserRepository $userRepository,
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $passwordHasher,
        private AuthorizationCheckerInterface $authorizationChecker,
    ) {
    }

    /**
     * @return list<UserRow> the accounts matching $filter, by email
     */
    public function rows(UserFilter $filter): array
    {
        return array_map(
            fn (User $user): UserRow => new UserRow(
                (int) $user->getId(),
                $user->getDisplayName(),
                (string) $user->getEmail(),
                $user->getRole(),
                $user->isActive() ? UserStatus::Active : UserStatus::Inactive,
                $this->authorizationChecker->isGranted(UserVoter::SET_STATUS, $user),
            ),
            $this->userRepository->findForAdmin($filter),
        );
    }

    public function create(UserData $data): User
    {
        $user = (new User())
            ->setEmail((string) $data->email)
            ->setFirstName($data->firstName)
            ->setLastName($data->lastName)
            ->setRoles([($data->role ?? throw new \LogicException('The role is validated.'))->value]);
        $user->setPassword($this->passwordHasher->hashPassword($user, (string) $data->plainPassword));

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    public function setActive(User $user, bool $active): void
    {
        $user->setActive($active);
        $this->entityManager->flush();
    }
}
