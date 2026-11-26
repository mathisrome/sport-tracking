<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\DataFixtures\UserFixtures;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * For WebTestCase/KernelTestCase: (re)creates a persisted user whose password is UserFixtures::PASSWORD.
 */
trait CreatesUsers
{
    /**
     * @param list<string> $roles
     */
    private static function createUser(string $email, array $roles): User
    {
        $container = static::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $em->createQuery('DELETE FROM '.User::class.' u WHERE u.email = :email')
            ->setParameter('email', $email)
            ->execute();

        $user = (new User())->setEmail($email)->setRoles($roles);
        $user->setPassword($container->get(UserPasswordHasherInterface::class)->hashPassword($user, UserFixtures::PASSWORD));
        $em->persist($user);
        $em->flush();

        return $user;
    }
}
