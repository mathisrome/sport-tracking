<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\DataFixtures\UserFixtures;
use App\Entity\Program;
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
     * @param ?Locale      $locale            profile language (null = browser language)
     * @param ?bool        $healthDataConsent null = not asked yet: the home page then leads to the question
     */
    private static function createUser(string $email, array $roles, ?Locale $locale = null, ?string $firstName = null, ?string $lastName = null, ?bool $healthDataConsent = true): User
    {
        self::deleteUser($email);

        $container = static::getContainer();
        $user = new User()->setEmail($email)->setRoles($roles)->setLocale($locale)->setFirstName($firstName)->setLastName($lastName);
        if (null !== $healthDataConsent) {
            $user->answerHealthDataConsent($healthDataConsent, new \DateTimeImmutable());
        }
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
        $em = static::getContainer()->get(EntityManagerInterface::class);
        // The programs this user wrote for others first: a real account deletion keeps them for their
        // athletes (AccountEraser), but they may use the user's private exercises, which go with them.
        $em->createQuery(\sprintf('DELETE FROM %s p WHERE p.author IN (SELECT u2 FROM %s u2 WHERE u2.email = :email)', Program::class, User::class))
            ->setParameter('email', $email)
            ->execute();
        $em->createQuery('DELETE FROM '.User::class.' u WHERE u.email = :email')
            ->setParameter('email', $email)
            ->execute();
    }
}
