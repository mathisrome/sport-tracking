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

    /** @var array<string, array{list<string>, string, string}> email => [roles, first name, last name] */
    private const array USERS = [
        'admin@admin.com' => [[User::ROLE_ADMIN], 'Alice', 'Admin'],
        'coach@coach.com' => [[User::ROLE_COACH], 'Camille', 'Coach'],
        'sportif@sportif.com' => [[User::ROLE_ATHLETE], 'Sacha', 'Sportif'],
        'claude.admin@sport-tracking.test' => [[User::ROLE_ADMIN], 'Claude', 'Admin'],
        'claude.coach@sport-tracking.test' => [[User::ROLE_COACH], 'Claude', 'Coach'],
        'claude.sportif@sport-tracking.test' => [[User::ROLE_ATHLETE], 'Claude', 'Sportif'],
    ];

    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        foreach (self::USERS as $email => [$roles, $firstName, $lastName]) {
            $user = new User()
                ->setEmail($email)
                ->setRoles($roles)
                ->setFirstName($firstName)
                ->setLastName($lastName);
            if (!\in_array(User::ROLE_ADMIN, $roles, true)) {
                $user->answerHealthDataConsent(true, new \DateTimeImmutable());
            }
            $user->setPassword($this->passwordHasher->hashPassword($user, self::PASSWORD));

            $manager->persist($user);
        }

        $manager->flush();
    }
}
