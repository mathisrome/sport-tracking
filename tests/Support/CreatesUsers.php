<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\DataFixtures\UserFixtures;
use App\Entity\User;
use App\Enum\Locale;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * For WebTestCase/KernelTestCase: (re)creates a persisted user whose password is UserFixtures::PASSWORD.
 */
trait CreatesUsers
{
    /**
     * @param list<string> $roles
     * @param ?Locale      $locale profile language (null = browser language)
     */
    private static function createUser(string $email, array $roles, ?Locale $locale = null, ?string $firstName = null, ?string $lastName = null): User
    {
        self::deleteUser($email);

        $container = static::getContainer();
        $user = (new User())->setEmail($email)->setRoles($roles)->setLocale($locale)->setFirstName($firstName)->setLastName($lastName);
        $user->setPassword($container->get(UserPasswordHasherInterface::class)->hashPassword($user, UserFixtures::PASSWORD));
        $em = $container->get(EntityManagerInterface::class);
        $em->persist($user);
        $em->flush();

        return $user;
    }

    /**
     * Removes the account with this email, if any (a test may create it, e.g. through a form).
     */
    private static function deleteUser(string $email): void
    {
        static::getContainer()->get(EntityManagerInterface::class)
            ->createQuery('DELETE FROM '.User::class.' u WHERE u.email = :email')
            ->setParameter('email', $email)
            ->execute();
    }
}
