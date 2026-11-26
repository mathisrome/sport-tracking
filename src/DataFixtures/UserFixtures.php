<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Development accounts, one short-email account per role for the developer, plus a "claude.*" set reserved for the AI assistant's own tests.
 * Every account uses the password self::PASSWORD.
 */
final class UserFixtures extends Fixture
{
    public const string PASSWORD = 'password';

    /** @var array<string, list<string>> email => roles */
    private const array USERS = [
        'admin@admin.com' => [User::ROLE_ADMIN],
        'coach@coach.com' => [User::ROLE_COACH],
        'sportif@sportif.com' => [User::ROLE_ATHLETE],
        'claude.admin@sport-tracking.test' => [User::ROLE_ADMIN],
        'claude.coach@sport-tracking.test' => [User::ROLE_COACH],
        'claude.sportif@sport-tracking.test' => [User::ROLE_ATHLETE],
    ];

    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        foreach (self::USERS as $email => $roles) {
            $user = (new User())
                ->setEmail($email)
                ->setRoles($roles);
            $user->setPassword($this->passwordHasher->hashPassword($user, self::PASSWORD));

            $manager->persist($user);
        }

        $manager->flush();
    }
}
